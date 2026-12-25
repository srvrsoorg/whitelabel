<?php

namespace Tests\Feature;

use App\Jobs\User\AutoRechargeWallet;
use App\Mail\Transaction\TransactionSuccessful;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\Payment;
use App\Models\Billing\PromoCode;
use App\Models\Billing\Transaction;
use App\Models\User;
use App\Services\Billing\PaymentNotAccepted;
use App\Services\Billing\Settlement;
use App\Services\WebhookService;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Srmklive\PayPal\Services\PayPal;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;
use WpOrg\Requests\Requests;
use WpOrg\Requests\Transport;

/** The real payment libraries against answers of our own: nothing here reaches a payment company. */
class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'USD', 'currency_symbol' => '$']);
        $this->user = User::factory()->create(['credits' => 5, 'country_code' => 'IN', 'region_code' => 'GJ', 'region_name' => 'Gujarat']);
        Sanctum::actingAs($this->user);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        Requests::$transport = [];
        parent::tearDown();
    }

    private function gateway(string $provider): Transaction
    {
        Payment::create(['provider' => $provider, 'mode' => 'sandbox', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);
        // 19.99 * 100 is 1998.99… for a computer: a cent must not get lost.
        $key = $this->postJson('/api/user/transactions', ['credits' => 19.99, 'payment_gateway' => $provider])->assertOk()->json('transaction.key');

        return Transaction::where('key', $key)->sole();
    }

    private function assertCredited(Transaction $transaction, string $id): void
    {
        $this->assertSame(1, (int) $transaction->fresh()->status);
        $this->assertSame($id, $transaction->fresh()->transaction_id);
        $this->assertEqualsWithDelta(24.99, (float) $this->user->fresh()->credits, 0.0001);
        Mail::assertQueued(TransactionSuccessful::class);
    }

    /** @param array<string, array> $answers "method path" => body */
    private function stripe(array $answers): object
    {
        $client = new class($answers) implements ClientInterface
        {
            public array $asked = [];

            public function __construct(private array $answers) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $path = $method.' '.parse_url($absUrl, PHP_URL_PATH);
                $this->asked[$path] = $params;
                if (! isset($this->answers[$path])) {
                    return [json_encode(['error' => ['type' => 'invalid_request_error', 'message' => "No answer for $path"]]), 404, []];
                }

                return [json_encode($this->answers[$path]), 200, []];
            }
        };
        ApiRequestor::setHttpClient($client);

        return $client;
    }

    public function test_a_customer_does_not_read_about_the_resellers_keys(): void
    {
        $transaction = $this->gateway('Stripe');
        $this->user->forceFill(['stripe_id' => 'cus_1'])->save();
        // Every request is refused.
        $this->stripe([]);
        $this->postJson("/api/user/transactions/execute/{$transaction->key}?state=x")->assertStatus(500)
            ->assertExactJson(['message' => 'Payments with Stripe are not possible at the moment. Please choose another way.']);
        $this->assertSame(2, (int) $transaction->fresh()->status);

        $transaction->update(['status' => 1]);
        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertJsonPath('message', 'This is already paid.');
    }

    public function test_an_unpaid_order_has_no_payment_date(): void
    {
        $this->assertNull($this->gateway('Stripe')->paid_at);
    }

    public function test_stripe_checkout(): void
    {
        $transaction = $this->gateway('Stripe');
        $customer = ['id' => 'cus_1', 'object' => 'customer'];
        $stripe = $this->stripe([
            'post /v1/customers' => $customer,
            'get /v1/customers/cus_1' => $customer,
            'post /v1/customers/cus_1' => $customer,
            'post /v1/checkout/sessions' => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://pay.test/cs_1'],
            'get /v1/checkout/sessions/cs_1' => $this->checkoutSession($transaction),
        ]);

        $this->postJson("/api/user/transactions/execute/{$transaction->key}?state=x")->assertOk()->assertJsonPath('transaction.payment_link', 'https://pay.test/cs_1');
        $this->assertSame('cus_1', $this->user->fresh()->stripe_id);
        $session = $stripe->asked['post /v1/checkout/sessions'];
        $this->assertSame('payment', $session['mode']);
        $this->assertEquals(1999, $session['line_items'][0]['price_data']['unit_amount_decimal']);
        $this->assertSame('cus_1', $session['customer']);
        $this->assertSame($transaction->key, $session['client_reference_id']);

        $this->postJson("/api/user/transactions/verify/{$transaction->key}?session_id=cs_1")->assertOk();
        $this->assertCredited($transaction, 'cs_1');
    }

    /** What Stripe keeps of a paid checkout of this transaction. */
    private function checkoutSession(Transaction $transaction, array $other = []): array
    {
        return $other + ['id' => 'cs_1', 'object' => 'checkout.session', 'status' => 'complete', 'payment_status' => 'paid', 'client_reference_id' => $transaction->key, 'amount_total' => 1999, 'currency' => 'usd'];
    }

    private function verifyStripe(Transaction $transaction, array $session)
    {
        $this->stripe(['get /v1/checkout/sessions/cs_1' => $session]);

        return $this->postJson("/api/user/transactions/verify/{$transaction->key}?session_id=cs_1");
    }

    private function assertNothingAdded(Transaction $transaction, int $status = 2): void
    {
        $this->assertEquals(5, $this->user->fresh()->credits);
        $this->assertSame($status, (int) $transaction->fresh()->status);
        Mail::assertNothingQueued();
    }

    public function test_a_stripe_checkout_that_was_not_paid_adds_nothing(): void
    {
        $webhooks = $this->spy(WebhookService::class);
        $transaction = $this->gateway('Stripe');

        $this->verifyStripe($transaction, $this->checkoutSession($transaction, ['status' => 'complete', 'payment_status' => 'unpaid']))->assertStatus(202);
        $this->assertNothingAdded($transaction);
        $this->verifyStripe($transaction, $this->checkoutSession($transaction, ['status' => 'open', 'payment_status' => 'unpaid']))->assertStatus(500);
        $this->assertNothingAdded($transaction, 0);
        $webhooks->shouldHaveReceived('send')->withArgs(fn ($type, $action) => $type === 'Transaction' && $action === 'Failed')->once();
        // The customer pays after all.
        $this->verifyStripe($transaction, $this->checkoutSession($transaction))->assertOk();
        $this->assertCredited($transaction, 'cs_1');
    }

    public function test_a_stripe_payment_counts_for_its_own_transaction_only(): void
    {
        $transaction = $this->gateway('Stripe');

        foreach ([['client_reference_id' => 'another'], ['client_reference_id' => null], ['amount_total' => 500], ['currency' => 'inr']] as $other) {
            $this->verifyStripe($transaction, $this->checkoutSession($transaction, $other))->assertStatus(422);
        }
        $this->assertNothingAdded($transaction);
    }

    public function test_a_payment_is_credited_once_however_often_it_is_checked(): void
    {
        $transaction = $this->gateway('Stripe');
        $stale = $transaction->fresh();
        $this->verifyStripe($transaction, $this->checkoutSession($transaction))->assertOk();
        $this->verifyStripe($transaction, $this->checkoutSession($transaction))->assertOk();
        $this->assertCredited($transaction, 'cs_1');

        // A second request that read the transaction before the first one was done.
        $this->assertFalse(app(Settlement::class)->settle($stale, 'cs_1'));
        // The same payment for another transaction.
        $second = $this->user->transactions()->create(['key' => 'second', 'payment_gateway' => 'Stripe', 'base_amount' => 500, 'final_amount' => 500, 'status' => 2]);
        $this->assertThrows(fn () => app(Settlement::class)->settle($second, 'cs_1'), PaymentNotAccepted::class);
        $this->assertCredited($transaction, 'cs_1');
        Mail::assertQueuedCount(1);
    }

    public function test_a_refunded_transaction_cannot_be_paid_again(): void
    {
        $transaction = $this->gateway('Stripe');
        $transaction->update(['status' => 3]);
        $this->verifyStripe($transaction, $this->checkoutSession($transaction))->assertNotFound();
        $this->assertFalse(app(Settlement::class)->settle($transaction, 'cs_1'));
        $this->assertNothingAdded($transaction, 3);
    }

    public function test_a_customer_reaches_only_their_own_transactions(): void
    {
        $transaction = $this->gateway('Stripe');
        Sanctum::actingAs(User::factory()->create());
        $this->verifyStripe($transaction, $this->checkoutSession($transaction))->assertNotFound();
        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertNotFound();
        $this->assertNothingAdded($transaction);
    }

    public function test_the_hourly_charge_of_the_same_moment_is_kept(): void
    {
        $transaction = $this->gateway('Stripe');
        $transaction->load('user');
        User::whereKey($this->user->id)->decrement('credits', 2);

        app(Settlement::class)->settle($transaction, 'cs_1');

        $this->assertEqualsWithDelta(22.99, (float) $this->user->fresh()->credits, 0.0001);
    }

    public function test_a_promo_code_counts_once_and_closes_the_other_open_transactions(): void
    {
        $code = PromoCode::create(['type' => 'discount', 'code' => 'SAVE10', 'discount' => 10, 'customer_type' => 'all', 'usable' => 1]);
        $make = fn (string $key, int $status) => $this->user->transactions()->create(['key' => $key, 'payment_gateway' => 'Stripe', 'base_amount' => 9, 'discount_amount' => 1, 'final_amount' => 9, 'status' => $status, 'promo_code_id' => $code->id]);
        [$paid, $open, $refunded] = [$make('a', 2), $make('b', 2), $make('c', 3)];

        $this->assertTrue(app(Settlement::class)->settle($paid, 'x1'));

        $this->assertEquals(15, $this->user->fresh()->credits);
        $this->assertSame([1, 0, 3], array_map(fn ($t) => (int) $t->fresh()->status, [$paid, $open, $refunded]));
        $this->assertSame(1, (int) $code->fresh()->usage);
        $this->assertTrue($code->fresh()->expires_at->lte(now()));
    }

    public function test_stripe_auto_recharge(): void
    {
        Payment::create(['provider' => 'Stripe', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);
        $this->user->billingDetail()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'address' => 'Street 1', 'city' => 'Surat', 'region' => 'Gujarat', 'country' => 'India', 'country_code' => 'IN', 'postal_code' => '1']);
        $this->user->forceFill(['stripe_id' => 'cus_1', 'auto_recharge_enabled' => true, 'auto_recharge_minimum_credit' => 10, 'auto_recharge_amount' => 19.99, 'auto_recharge_payment_gateway' => 'Stripe'])->save();
        $card = ['id' => 'pm_1', 'object' => 'payment_method', 'customer' => 'cus_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']];
        $stripe = $this->stripe([
            'get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => $card]],
            'get /v1/payment_methods/pm_1' => $card,
            'post /v1/payment_intents' => ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded'],
        ]);

        (new AutoRechargeWallet($this->user->fresh()))->handle();

        $this->assertSame(1999, $stripe->asked['post /v1/payment_intents']['amount'] ?? null);
        $this->assertCredited($this->user->transactions()->sole(), 'pi_1');
        $this->assertSame('Auto-recharge: payment of $19.99 received. $19.99 added to the credits.', $this->user->activities()->sole()->content);
    }

    /** A customer below the limit with a card, and what Stripe answers. */
    private function autoRecharge(array $answers): object
    {
        Payment::create(['provider' => 'Stripe', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);
        $this->user->billingDetail()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'address' => 'Street 1', 'city' => 'Surat', 'region' => 'Gujarat', 'country' => 'India', 'country_code' => 'IN', 'postal_code' => '1']);
        $this->user->forceFill(['stripe_id' => 'cus_1', 'auto_recharge_enabled' => true, 'auto_recharge_minimum_credit' => 10, 'auto_recharge_amount' => 19.99, 'auto_recharge_payment_gateway' => 'Stripe'])->save();
        $card = ['id' => 'pm_1', 'object' => 'payment_method', 'customer' => 'cus_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242']];

        return $this->stripe($answers + ['get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => $card]], 'get /v1/payment_methods/pm_1' => $card]);
    }

    private function openAutoRecharge(): Transaction
    {
        return $this->user->transactions()->create(['service' => 'Auto recharge wallet credits.', 'payment_gateway' => 'Stripe', 'base_amount' => 19.99, 'final_amount' => 19.99, 'key' => 'OPEN', 'status' => 2]);
    }

    public function test_two_auto_recharges_at_once_take_the_money_once(): void
    {
        $stripe = $this->autoRecharge(['post /v1/payment_intents' => ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded']]);
        $lock = Cache::lock('auto-recharge:'.$this->user->id, 900);
        $lock->get();

        (new AutoRechargeWallet($this->user))->handle();
        $this->assertSame([], $stripe->asked, 'The other one is at work.');

        $lock->release();
        (new AutoRechargeWallet($this->user))->handle();
        (new AutoRechargeWallet($this->user))->handle();
        $this->assertCredited($this->user->transactions()->sole(), 'pi_1');
        $this->assertSame($this->user->transactions()->sole()->key, $stripe->asked['post /v1/payment_intents']['metadata']['transaction_key']);
    }

    public function test_an_auto_recharge_without_an_answer_is_not_paid_twice(): void
    {
        $this->autoRecharge([]);
        ApiRequestor::setHttpClient(new class implements ClientInterface
        {
            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                if ($method === 'post') {
                    throw new ApiConnectionException('The connection broke.');
                }

                return [json_encode(['id' => 'cus_1', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => ['id' => 'pm_1', 'object' => 'payment_method', 'customer' => 'cus_1', 'card' => ['last4' => '4242']]]]), 200, []];
            }
        });
        (new AutoRechargeWallet($this->user))->handle();
        $transaction = $this->user->transactions()->sole();
        $this->assertSame(2, (int) $transaction->status);
        $this->assertSame([], $this->user->activities()->pluck('content')->all());

        // The next hour: Stripe has taken the money.
        $stripe = $this->stripe(['get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer'], 'get /v1/payment_intents' => ['object' => 'list', 'data' => [
            ['id' => 'pi_0', 'object' => 'payment_intent', 'status' => 'succeeded', 'metadata' => ['transaction_key' => 'ANOTHER']],
            ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'succeeded', 'metadata' => ['transaction_key' => $transaction->key]],
        ]]]);
        (new AutoRechargeWallet($this->user))->handle();
        $this->assertArrayNotHasKey('post /v1/payment_intents', $stripe->asked);
        $this->assertCredited($transaction, 'pi_1');
        $this->assertSame(['Auto-recharge: payment of $19.99 received. $19.99 added to the credits.'], $this->user->activities()->pluck('content')->all());
    }

    public function test_an_open_auto_recharge_stripe_never_saw_makes_room_for_a_new_one(): void
    {
        $this->autoRecharge(['get /v1/payment_intents' => ['object' => 'list', 'data' => []], 'post /v1/payment_intents' => ['id' => 'pi_2', 'object' => 'payment_intent', 'status' => 'succeeded']]);
        $open = $this->openAutoRecharge();

        (new AutoRechargeWallet($this->user))->handle();

        $this->assertSame(0, (int) $open->fresh()->status);
        $this->assertCredited($this->user->transactions()->where('key', '!=', 'OPEN')->sole(), 'pi_2');
    }

    public function test_an_auto_recharge_that_is_still_processing_adds_nothing(): void
    {
        $payment = ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'processing'];
        $this->autoRecharge(['post /v1/payment_intents' => $payment]);
        (new AutoRechargeWallet($this->user))->handle();
        $transaction = $this->user->transactions()->sole();
        $this->assertNothingAdded($transaction);

        $stripe = $this->stripe(['get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer'], 'get /v1/payment_intents' => ['object' => 'list', 'data' => [$payment + ['metadata' => ['transaction_key' => $transaction->key]]]]]);
        (new AutoRechargeWallet($this->user))->handle();
        $this->assertArrayNotHasKey('post /v1/payment_intents', $stripe->asked);
        $this->assertNothingAdded($transaction);
    }

    public function test_a_failing_auto_recharge_is_one_line_a_day(): void
    {
        Payment::create(['provider' => 'Stripe', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);
        $this->user->forceFill(['stripe_id' => 'cus_1', 'auto_recharge_enabled' => true, 'auto_recharge_minimum_credit' => 10, 'auto_recharge_amount' => 19.99, 'auto_recharge_payment_gateway' => 'Stripe'])->save();
        $this->stripe(['get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => null], 'default_source' => null]]);
        $try = fn () => (new AutoRechargeWallet($this->user->fresh()))->handle();

        $try();
        $try();
        $this->assertSame(['Auto-recharge of $19.99 failed.'], $this->user->activities()->pluck('content')->all());
        Mail::assertQueuedCount(1);
        $this->travel(25)->hours();
        $try();
        $this->assertSame(2, $this->user->activities()->count());
    }

    public function test_the_cards_in_the_activity_log(): void
    {
        $card = fn (string $id, string $last4) => ['id' => $id, 'object' => 'payment_method', 'customer' => 'cus_1', 'type' => 'card', 'card' => ['brand' => 'visa', 'last4' => $last4]];
        $customer = ['id' => 'cus_1', 'object' => 'customer', 'invoice_settings' => ['default_payment_method' => $card('pm_1', '4242')]];
        Payment::create(['provider' => 'Stripe', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);
        $this->user->forceFill(['stripe_id' => 'cus_1'])->save();
        Sanctum::actingAs($this->user->fresh());
        $this->stripe([
            'get /v1/customers/cus_1' => $customer, 'post /v1/customers/cus_1' => $customer,
            'get /v1/payment_methods/pm_1' => $card('pm_1', '4242'), 'get /v1/payment_methods/pm_2' => $card('pm_2', '1881'),
            'post /v1/payment_methods/pm_2/detach' => $card('pm_2', '1881'),
        ]);

        $this->patchJson('/api/auto-recharge/default-payment-method', ['payment_method_id' => 'pm_1'])->assertOk();
        $this->deleteJson('/api/auto-recharge/default-payment-method', ['payment_method_id' => 'pm_2'])->assertOk();

        $this->assertSame(['Card ending in 4242 is now used for auto-recharge.', 'Card ending in 1881 removed.'], $this->user->activities()->orderBy('id')->pluck('content')->all());
    }

    /** @param array<int, array> $answers bodies in order; a token is given before each new client */
    private function paypal(array $answers): \ArrayObject
    {
        $asked = new \ArrayObject;
        $answer = function ($request) use (&$answers, $asked) {
            if (str_contains($request->getUri()->getPath(), 'oauth2')) {
                return new Response(200, [], json_encode(['access_token' => 'T', 'token_type' => 'Bearer']));
            }
            $asked[] = $request;

            return new Response(200, [], json_encode(array_shift($answers)));
        };
        $client = new Client(['handler' => fn ($request) => Create::promiseFor($answer($request))]);
        $this->app->bind(PayPal::class, fn () => new class($client) extends PayPal
        {
            public function __construct(private Client $fake)
            {
                parent::__construct();
            }

            public function setClient($client = null): void
            {
                parent::setClient($this->fake);
            }
        });

        return $asked;
    }

    private function order(Transaction $transaction, string $status, ?string $capture = null, array $unit = []): array
    {
        return ['id' => 'O1', 'status' => $status, 'purchase_units' => [$unit + [
            'custom_id' => $transaction->key, 'amount' => ['currency_code' => 'USD', 'value' => '19.99'],
            'payments' => $capture ? ['captures' => [['id' => 'C1', 'status' => $capture]]] : [],
        ]]];
    }

    private function verifyPaypal(Transaction $transaction, string $order = 'O1')
    {
        return $this->postJson("/api/user/transactions/verify/{$transaction->key}", ['payer_id' => 'P', 'token' => $order]);
    }

    public function test_paypal(): void
    {
        $transaction = $this->gateway('Paypal');
        $asked = $this->paypal([
            ['id' => 'O1', 'links' => [['rel' => 'approve', 'href' => 'https://pay.test/O1']]],
            $this->order($transaction, 'APPROVED'),
            ['id' => 'O1', 'status' => 'COMPLETED'],
            $this->order($transaction, 'COMPLETED', 'COMPLETED'),
        ]);

        $this->postJson("/api/user/transactions/execute/{$transaction->key}?state=x")->assertOk()->assertJsonPath('transaction.payment_link', 'https://pay.test/O1');
        $this->verifyPaypal($transaction)->assertOk();

        $this->assertCredited($transaction, 'O1');
        $unit = json_decode((string) $asked[0]->getBody(), true)['purchase_units'][0];
        $this->assertSame([$transaction->key, 'USD'], [$unit['custom_id'], $unit['amount']['currency_code']]);
        $this->assertEquals(19.99, $unit['amount']['value']);
        $this->assertSame(['POST /v2/checkout/orders', 'GET /v2/checkout/orders/O1', 'POST /v2/checkout/orders/O1/capture', 'GET /v2/checkout/orders/O1'],
            array_map(fn ($r) => $r->getMethod().' '.$r->getUri()->getPath(), $asked->getArrayCopy()));
        $this->assertSame('Bearer T', $asked[2]->getHeaderLine('Authorization'));
    }

    public function test_a_paypal_order_of_something_else_is_refused_before_money_is_taken(): void
    {
        $transaction = $this->gateway('Paypal');
        foreach ([['custom_id' => 'another'], ['amount' => ['currency_code' => 'USD', 'value' => '5.00']], ['amount' => ['currency_code' => 'INR', 'value' => '19.99']]] as $unit) {
            $asked = $this->paypal([$this->order($transaction, 'APPROVED', null, $unit)]);
            $this->verifyPaypal($transaction)->assertStatus(422);
            $this->assertCount(1, $asked);
        }
        $asked = $this->paypal([]);
        $this->verifyPaypal($transaction, '../../payments/x')->assertStatus(422);
        $this->assertCount(0, $asked);
        $this->assertNothingAdded($transaction);
    }

    public function test_a_paypal_payment_that_is_not_there_yet_or_was_cancelled(): void
    {
        $transaction = $this->gateway('Paypal');
        $this->paypal([$this->order($transaction, 'COMPLETED', 'PENDING')]);
        $this->verifyPaypal($transaction)->assertStatus(202);
        $this->paypal([['error' => ['name' => 'INTERNAL_SERVER_ERROR']]]);
        $this->verifyPaypal($transaction)->assertStatus(500);
        $this->assertNothingAdded($transaction);
        // Back without paying.
        $this->postJson("/api/user/transactions/verify/{$transaction->key}")->assertStatus(500)->assertJsonPath('message', 'The payment was not completed. You can try again.');
        $this->assertNothingAdded($transaction, 0);
    }

    private function razorpay(Transaction $transaction, array $payment = [], array $order = []): void
    {
        RazorpayAnswers::$asked = [];
        RazorpayAnswers::$payment = $payment + ['id' => 'pay_1', 'entity' => 'payment', 'status' => 'captured', 'order_id' => 'order_1', 'amount' => 1999, 'currency' => 'USD', 'notes' => ['transaction_key' => $transaction->key]];
        RazorpayAnswers::$order = $order + ['id' => 'order_1', 'entity' => 'order', 'amount' => 1999, 'currency' => 'USD', 'notes' => ['transaction_key' => $transaction->key]];
        foreach ([[], ['ssl' => true]] as $capabilities) {
            Requests::$transport[serialize($capabilities)] = RazorpayAnswers::class;
        }
    }

    public function test_razorpay(): void
    {
        $transaction = $this->gateway('Razorpay');
        $this->razorpay($transaction);

        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertOk()->assertJsonPath('transaction.payment_link', 'order_1')
            ->assertJsonPath('order', ['amount' => 1999, 'currency' => 'USD']);
        $sent = json_encode(RazorpayAnswers::$asked[0]);
        $this->assertStringContainsString('1999', $sent);
        $this->assertStringContainsString($transaction->key, $sent);
        $this->postJson("/api/user/transactions/verify/{$transaction->key}?razorpay_payment_id=pay_1")->assertOk();

        $this->assertCredited($transaction, 'pay_1');
    }

    public function test_a_razorpay_payment_of_something_else_is_refused(): void
    {
        $transaction = $this->gateway('Razorpay');
        $verify = fn () => $this->postJson("/api/user/transactions/verify/{$transaction->key}?razorpay_payment_id=pay_1");

        // The notes of the payment itself come from the browser: they prove nothing.
        foreach ([['notes' => ['transaction_key' => 'another']], ['notes' => []], ['amount' => 500], ['currency' => 'INR']] as $order) {
            $this->razorpay($transaction, [], $order);
            $verify()->assertStatus(422);
        }
        $this->razorpay($transaction, ['order_id' => null]);
        $verify()->assertStatus(422);
        $this->assertNothingAdded($transaction);
        $this->razorpay($transaction, ['status' => 'failed']);
        $verify()->assertStatus(500);
        $this->assertNothingAdded($transaction, 0);
    }

    /** In yen: 1000 is 1000, not 100000. */
    public function test_a_currency_without_cents_through_every_step(): void
    {
        BillingDetail::query()->update(['currency' => 'JPY']);
        $pay = function (string $gateway) {
            Payment::create(['provider' => $gateway, 'mode' => 'sandbox', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);

            return Transaction::where('key', $this->postJson('/api/user/transactions', ['credits' => 1000, 'payment_gateway' => $gateway])->assertOk()->json('transaction.key'))->sole();
        };

        $transaction = $pay('Stripe');
        $customer = ['id' => 'cus_1', 'object' => 'customer'];
        $answers = ['post /v1/customers' => $customer, 'get /v1/customers/cus_1' => $customer, 'post /v1/customers/cus_1' => $customer, 'post /v1/checkout/sessions' => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://pay.test/cs_1']];
        $stripe = $this->stripe($answers);
        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertOk();
        $this->assertEquals(1000, $stripe->asked['post /v1/checkout/sessions']['line_items'][0]['price_data']['unit_amount_decimal']);
        $this->verifyStripe($transaction, $this->checkoutSession($transaction, ['amount_total' => 100000, 'currency' => 'jpy']))->assertStatus(422);
        $this->verifyStripe($transaction, $this->checkoutSession($transaction, ['amount_total' => 1000, 'currency' => 'jpy']))->assertOk();

        $transaction = $pay('Razorpay');
        $this->razorpay($transaction, ['amount' => 1000, 'currency' => 'JPY'], ['amount' => 1000, 'currency' => 'JPY']);
        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertOk()->assertJsonPath('order', ['amount' => 1000, 'currency' => 'JPY']);
        $this->postJson("/api/user/transactions/verify/{$transaction->key}?razorpay_payment_id=pay_1")->assertOk();

        $transaction = $pay('Paypal');
        $unit = ['amount' => ['currency_code' => 'JPY', 'value' => '1000']];
        $asked = $this->paypal([['id' => 'O1', 'links' => [['rel' => 'approve', 'href' => 'https://pay.test/O1']]], $this->order($transaction, 'COMPLETED', 'COMPLETED', $unit)]);
        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertOk();
        $this->assertSame('1000', json_decode((string) $asked[0]->getBody(), true)['purchase_units'][0]['amount']['value']);
        $this->verifyPaypal($transaction)->assertOk();

        $this->assertEquals(3005, $this->user->fresh()->credits);
    }

    private function lemonSqueezy(string $key, array $attributes = [], string $secret = 'sk_test_x')
    {
        $body = json_encode(['meta' => ['event_name' => 'order_created', 'custom_data' => ['transaction_key' => $key]], 'data' => ['id' => '77', 'attributes' => $attributes + ['status' => 'paid', 'total' => 2359]]]);

        return $this->call('POST', '/api/lemon-squeezy/webhook', [], [], [], ['HTTP_X_SIGNATURE' => hash_hmac('sha256', $body, $secret), 'CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_lemon_squeezy(): void
    {
        $transaction = $this->gateway('Lemonsqueezy');
        $this->postJson("/api/user/transactions/verify/{$transaction->key}")->assertStatus(202);
        $this->lemonSqueezy($transaction->key, secret: 'wrong')->assertUnauthorized();
        $this->lemonSqueezy($transaction->key, ['total' => 500])->assertOk();
        $this->lemonSqueezy($transaction->key, ['status' => 'pending'])->assertOk();
        $this->assertNothingAdded($transaction);

        // Its tax comes on top.
        $this->lemonSqueezy($transaction->key)->assertOk()->assertJsonPath('message', 'Webhook processed successfully.');
        $this->lemonSqueezy($transaction->key)->assertOk();
        $this->postJson("/api/user/transactions/verify/{$transaction->key}")->assertOk();
        $this->assertCredited($transaction, '77');
        Mail::assertQueuedCount(1);
    }

    public function test_the_saved_cards_without_stripe(): void
    {
        $client = $this->stripe([]);

        $this->getJson('/api/auto-recharge/payment-method-status')->assertOk()
            ->assertExactJson(['has_default_payment_method' => false, 'default_payment_method' => null, 'payment_methods' => []]);
        $this->deleteJson('/api/auto-recharge/default-payment-method')->assertStatus(422)->assertJsonValidationErrors('payment_method_id');
        $this->deleteJson('/api/auto-recharge/default-payment-method', ['payment_method_id' => 'pm_1'])->assertNotFound();
        $this->patchJson('/api/auto-recharge/default-payment-method', ['payment_method_id' => 'pm_1'])->assertNotFound();
        $this->postJson('/api/auto-recharge/setup-session', ['gateway' => 'stripe'])->assertStatus(422);
        $this->postJson('/api/auto-recharge/verify-setup-session', ['session_id' => 'cs_1'])->assertStatus(422);

        $this->assertSame([], $client->asked);
        $this->assertNull($this->user->fresh()->stripe_id);
    }

    public function test_a_saved_card_must_come_from_the_customers_own_page(): void
    {
        Payment::create(['provider' => 'Stripe', 'client_id' => 'id', 'client_secret' => 'sk_test_x', 'enabled' => true]);
        $this->user->forceFill(['stripe_id' => 'cus_1'])->save();
        $stripe = $this->stripe([
            'get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer'],
            'get /v1/checkout/sessions/cs_2' => ['id' => 'cs_2', 'object' => 'checkout.session', 'status' => 'complete', 'customer' => 'cus_2', 'setup_intent' => 'seti_1'],
        ]);

        $this->postJson('/api/auto-recharge/verify-setup-session', ['session_id' => 'cs_2'])->assertStatus(422);
        $this->assertArrayNotHasKey('get /v1/setup_intents/seti_1', $stripe->asked);
    }
}

class RazorpayAnswers implements Transport
{
    public static array $asked = [];

    public static array $payment = [];

    public static array $order = [];

    public function request($url, $headers = [], $data = [], $options = [])
    {
        self::$asked[] = [parse_url($url, PHP_URL_PATH), $data];

        return "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n".json_encode(str_contains($url, '/payments/') ? self::$payment : self::$order);
    }

    public function request_multiple($requests, $options)
    {
        return [];
    }

    public static function test($capabilities = [])
    {
        return true;
    }
}
