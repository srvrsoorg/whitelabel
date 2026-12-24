<?php

namespace Tests\Feature;

use App\Jobs\User\AutoRechargeWallet;
use App\Mail\Transaction\TransactionSuccessful;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\Payment;
use App\Models\Billing\Transaction;
use App\Models\User;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Srmklive\PayPal\Services\PayPal;
use Stripe\ApiRequestor;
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

    public function test_stripe_checkout(): void
    {
        $transaction = $this->gateway('Stripe');
        $customer = ['id' => 'cus_1', 'object' => 'customer'];
        $stripe = $this->stripe([
            'post /v1/customers' => $customer,
            'get /v1/customers/cus_1' => $customer,
            'post /v1/customers/cus_1' => $customer,
            'post /v1/checkout/sessions' => ['id' => 'cs_1', 'object' => 'checkout.session', 'url' => 'https://pay.test/cs_1'],
            'get /v1/checkout/sessions/cs_1' => ['id' => 'cs_1', 'object' => 'checkout.session', 'status' => 'complete'],
        ]);

        $this->postJson("/api/user/transactions/execute/{$transaction->key}?state=x")->assertOk()->assertJsonPath('transaction.payment_link', 'https://pay.test/cs_1');
        $this->assertSame('cus_1', $this->user->fresh()->stripe_id);
        $session = $stripe->asked['post /v1/checkout/sessions'];
        $this->assertSame('payment', $session['mode']);
        $this->assertEquals(1999, $session['line_items'][0]['price_data']['unit_amount_decimal']);
        $this->assertSame('cus_1', $session['customer']);

        $this->postJson("/api/user/transactions/verify/{$transaction->key}?session_id=cs_1")->assertOk();
        $this->assertCredited($transaction, 'cs_1');
    }

    public function test_stripe_checkout_that_was_not_paid_adds_nothing(): void
    {
        $transaction = $this->gateway('Stripe');
        $this->user->update(['stripe_id' => 'cus_1']);
        $this->stripe([
            'get /v1/customers/cus_1' => ['id' => 'cus_1', 'object' => 'customer'],
            'get /v1/checkout/sessions/cs_1' => ['id' => 'cs_1', 'object' => 'checkout.session', 'status' => 'open'],
        ]);

        $this->postJson("/api/user/transactions/verify/{$transaction->key}?session_id=cs_1")->assertStatus(500);
        $this->assertEquals(5, $this->user->fresh()->credits);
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
    }

    public function test_paypal(): void
    {
        $transaction = $this->gateway('Paypal');
        $token = new Response(200, [], json_encode(['access_token' => 'T', 'token_type' => 'Bearer']));
        $asked = [];
        $stack = HandlerStack::create(new MockHandler([
            $token,
            new Response(201, [], json_encode(['id' => 'O1', 'links' => [['rel' => 'approve', 'href' => 'https://pay.test/O1']]])),
            $token,
            new Response(201, [], json_encode(['id' => 'O1', 'status' => 'COMPLETED'])),
        ]));
        $stack->push(Middleware::history($asked));
        $this->app->bind(PayPal::class, fn () => new class(new Client(['handler' => $stack])) extends PayPal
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

        $this->postJson("/api/user/transactions/execute/{$transaction->key}?state=x")->assertOk()->assertJsonPath('transaction.payment_link', 'https://pay.test/O1');
        $this->postJson("/api/user/transactions/verify/{$transaction->key}?payer_id=P&token=O1")->assertOk();

        $this->assertCredited($transaction, 'O1');
        $order = json_decode((string) $asked[1]['request']->getBody(), true);
        $this->assertSame('USD', $order['purchase_units'][0]['amount']['currency_code']);
        $this->assertEquals(19.99, $order['purchase_units'][0]['amount']['value']);
        $this->assertSame('/v2/checkout/orders/O1/capture', $asked[3]['request']->getUri()->getPath());
        $this->assertSame('Bearer T', $asked[3]['request']->getHeaderLine('Authorization'));
    }

    public function test_razorpay(): void
    {
        $transaction = $this->gateway('Razorpay');
        $fake = new class implements Transport
        {
            public static array $asked = [];

            public function request($url, $headers = [], $data = [], $options = [])
            {
                self::$asked[] = [parse_url($url, PHP_URL_PATH), $data];
                $body = str_contains($url, '/payments/') ? '{"id":"pay_1","entity":"payment","status":"captured"}' : '{"id":"order_1","entity":"order"}';

                return "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n".$body;
            }

            public function request_multiple($requests, $options)
            {
                return [];
            }

            public static function test($capabilities = [])
            {
                return true;
            }
        };
        foreach ([[], ['ssl' => true]] as $capabilities) {
            Requests::$transport[serialize($capabilities)] = $fake::class;
        }

        $this->postJson("/api/user/transactions/execute/{$transaction->key}")->assertOk()->assertJsonPath('transaction.payment_link', 'order_1');
        $this->postJson("/api/user/transactions/verify/{$transaction->key}?razorpay_payment_id=pay_1")->assertOk();

        $this->assertCredited($transaction, 'pay_1');
        $this->assertStringContainsString('1999', json_encode($fake::$asked[0][1]));
    }
}
