<?php

namespace Tests\Feature;

use App\Jobs\Subscription\CreditReminder;
use App\Models\Admin\AdminActivity;
use App\Models\Admin\BasicDetail;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Payment;
use App\Models\Admin\Configuration\Plan;
use App\Models\Admin\SiteSetting;
use App\Models\Admin\Webhook\WebhookEvent;
use App\Models\Billing\PromoCode;
use App\Models\Billing\Transaction;
use App\Models\Server\Server;
use App\Models\Server\Subscription;
use App\Models\Ticket;
use App\Models\User;
use App\Models\User\Activity;
use App\Services\ActivityLog;
use App\Services\Billing\Settlement;
use App\Services\LogLine;
use App\Services\Server\ServerCreation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** What the activity logs say after each action: clear, complete, by whom, and without secrets. */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Old-Secret-1';

    private User $admin;

    private User $ann;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();
        config(['app.serveravatar' => 'https://central.test']);
        BasicDetail::create(['key' => 'license_key', 'value' => 'KEY']);
        BillingDetail::create(['billing_mode' => 'prepaid', 'due_days' => 6, 'retention_period' => 4, 'currency' => 'USD', 'currency_symbol' => '$']);
        SiteSetting::create(['sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'x', 'color_code' => '159C8C']);
        $this->admin = User::factory()->create(['name' => 'Ravi', 'role' => 'administrator', 'password' => bcrypt(self::PASSWORD)]);
        $this->ann = User::factory()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'role' => 'customer', 'status' => 'active', 'credits' => 10, 'password' => bcrypt(self::PASSWORD), 'email_verified_at' => now(),
            'country_name' => 'Germany', 'country_code' => 'DE', 'region_name' => 'Berlin', 'region_code' => 'BE', 'timezone' => 'UTC']);
        $this->server = Server::factory()->create(['user_id' => $this->ann->id, 'name' => 'my-shop', 'ip' => '192.0.2.10', 'agent_status' => '1', 'sa_server_id' => 3000, 'sa_id_updated' => true]);
        Http::preventStrayRequests();
        Http::fake(['central.test/*login-link' => Http::response(['data' => ['url' => 'https://panel.test/SECRET-LINK']]), 'central.test/*' => Http::response([], 204)]);
    }

    /** Every line this test has made can be read in the other languages, to its last word. */
    protected function tearDown(): void
    {
        $known = json_decode((string) file_get_contents(lang_path('de.json')), true);
        $missing = [];
        $look = function (array $line) use (&$look, &$missing, $known): void {
            $missing = isset($known[$line[0]]) ? $missing : [...$missing, $line[0]];
            foreach ($line[1] ?? [] as $value) {
                array_map($look, is_array($value) ? $value['lines'] ?? [$value['line']] : []);
            }
        };
        foreach ([Activity::all(), AdminActivity::all()] as $log) {
            foreach ($log as $line) {
                $this->assertSame($line->content, (string) LogLine::fromParts($line->parts));
                array_map($look, [$line->parts, [$line->on], [$line->action]]);
            }
        }
        parent::tearDown();
        $this->assertSame([], array_values(array_unique($missing)), 'add these to every file in lang/');
    }

    private function as(User $user): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user->fresh());

        return $this;
    }

    /** The newest line a customer sees. */
    private function customerLine(?User $user = null): ?string
    {
        return Activity::where('user_id', ($user ?? $this->ann)->id)->latest('id')->value('content');
    }

    private function adminLine(): ?string
    {
        return AdminActivity::latest('id')->value('content');
    }

    private function account(array $changes = []): array
    {
        return $changes + ['name' => 'Ann', 'email' => 'ann@example.com', 'email_verified_at' => true, 'credits' => 10, 'is_admin' => false, 'country_name' => 'Germany', 'country_code' => 'DE', 'region_name' => 'Berlin', 'region_code' => 'BE', 'status' => 'active', 'timezone' => 'UTC'];
    }

    // ---- The customer ------------------------------------------------------

    public function test_what_a_customer_does_with_the_account(): void
    {
        $this->as($this->ann);
        $profile = ['name' => 'Anna', 'country_name' => 'Germany', 'country_code' => 'DE', 'region_name' => 'Hamburg', 'region_code' => 'HH', 'timezone' => 'UTC'];
        $this->patchJson('/api/user/update', $profile)->assertOk();
        $this->assertSame('Profile changed: name from Ann to Anna, region from Berlin to Hamburg.', $this->customerLine());
        $this->patchJson('/api/user/update', $profile)->assertOk();
        $this->assertSame(1, Activity::count(), 'nothing changed, nothing to say');

        $this->patchJson('/api/user/confirmation-timer', ['confirmation_timer' => 1])->assertOk();
        $this->assertSame('Confirmation timer set to 1 second.', $this->customerLine());

        $this->patchJson('/api/toggle-two-fa')->assertOk();
        $this->assertSame('Two-factor login switched on.', $this->customerLine());
        $this->getJson('/api/regenerate-backup-codes')->assertOk();
        $this->assertSame('New backup codes for the two-factor login created.', $this->customerLine());
        $this->getJson('/api/send-backup-codes')->assertOk();
        $this->assertSame('Backup codes for the two-factor login sent by email.', $this->customerLine());
        $this->ann->update(['google2fa_enable' => true]);
        $this->as($this->ann)->postJson('/api/toggle-google-twofa')->assertOk();
        $this->assertSame('Two-factor login with an authenticator app switched off.', $this->customerLine());
        $this->patchJson('/api/toggle-two-fa')->assertOk();
        $this->assertSame('Two-factor login switched off.', $this->customerLine());

        $this->patchJson('/api/user/change-password', ['current_password' => self::PASSWORD, 'new_password' => 'New-Secret-2', 'new_password_confirmation' => 'New-Secret-2'])->assertOk();
        $this->assertSame('Password changed.', $this->customerLine());

        $billing = ['name' => 'Ann', 'email' => 'ann@example.com', 'address' => 'Street 1', 'city' => 'Berlin', 'postal_code' => '10115', 'country' => 'Germany', 'country_code' => 'DE', 'region' => 'Berlin', 'region_code' => 'BE', 'tax_numbers' => [['name' => 'VAT', 'value' => '1']]];
        $this->patchJson('/api/billing-details', $billing)->assertOk();
        $this->assertSame('Billing details added.', $this->customerLine());
        $this->patchJson('/api/billing-details', ['city' => 'Bonn', 'tax_numbers' => []] + $billing)->assertOk();
        $this->assertSame('Billing details changed: city, tax numbers.', $this->customerLine());

        $this->patchJson('/api/reminder-minimum-credit', ['reminder_minimum_credit' => 25])->assertOk();
        $this->assertSame('Credit reminder set to $25.00.', $this->customerLine());
        $this->patchJson('/api/reminder-minimum-credit', ['reminder_minimum_credit' => null])->assertOk();
        $this->assertSame('Credit reminder switched off.', $this->customerLine());

        Payment::create(['provider' => 'Stripe', 'client_id' => 'x', 'client_secret' => 'x', 'mode' => 'live', 'enabled' => true]);
        $auto = ['auto_recharge_enabled' => true, 'auto_recharge_minimum_credit' => 5, 'auto_recharge_amount' => 20, 'auto_recharge_payment_gateway' => 'Stripe'];
        $this->patchJson('/api/auto-recharge', $auto)->assertOk();
        $this->assertSame('Auto-recharge switched on: $20.00 when the credits fall to $5.00.', $this->customerLine());
        $this->patchJson('/api/auto-recharge', ['auto_recharge_amount' => 30] + $auto)->assertOk();
        $this->assertSame('Auto-recharge changed: $30.00 when the credits fall to $5.00.', $this->customerLine());
        $this->patchJson('/api/auto-recharge', ['auto_recharge_enabled' => false])->assertOk();
        $this->assertSame('Auto-recharge switched off.', $this->customerLine());

        // The own address of the customer, on each line.
        $this->assertSame(['127.0.0.1'], Activity::distinct()->pluck('ip')->all());
        $this->assertStringNotContainsString('Secret', Activity::pluck('content')->implode(' '));
    }

    public function test_the_ways_without_a_login(): void
    {
        $this->postJson('/api/register', ['name' => 'Bob', 'email' => 'bob@example.com', 'country_name' => 'India', 'country_code' => 'IN', 'region_name' => 'Gujarat', 'region_code' => 'GJ', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'terms' => true])->assertOk();
        $bob = User::where('email', 'bob@example.com')->sole();
        $this->assertSame('Account created.', $this->customerLine($bob));
        $this->getJson('/api/verify/'.$bob->metas()->where('name', 'verification_token')->value('value'))->assertOk();
        $this->assertSame('Email address confirmed.', $this->customerLine($bob));

        DB::table('password_resets')->insert(['email' => 'ann@example.com', 'token' => 'TOKEN', 'created_at' => now()]);
        $this->postJson('/api/reset-password', ['token' => 'TOKEN', 'password' => 'New-Secret-2', 'password_confirmation' => 'New-Secret-2'])->assertOk();
        $this->assertSame('Password changed with the "Forgot password" link.', $this->customerLine());
    }

    public function test_tickets(): void
    {
        $this->as($this->ann)->postJson('/api/user/tickets', ['title' => 'My domain', 'department' => 'technical', 'description' => 'Help'])->assertOk();
        $id = Ticket::sole()->id;
        $this->assertSame("Ticket #{$id} created: My domain", $this->customerLine());
        $this->postJson("/api/user/tickets/{$id}/reply", ['reply' => 'More'])->assertOk();
        $this->assertSame("Reply to ticket #{$id} sent.", $this->customerLine());
        $this->patchJson("/api/user/tickets/{$id}/closed")->assertOk();
        $this->assertSame("Ticket #{$id} closed.", $this->customerLine());

        $this->as($this->admin)->patchJson("/api/admin/tickets/{$id}/open")->assertOk();
        $this->assertSame("Ticket #{$id} of customer Ann (#{$this->ann->id}) opened again.", $this->adminLine());
        $this->assertSame("Ticket #{$id} opened again (by an administrator).", $this->customerLine());
        $this->postJson("/api/admin/tickets/{$id}/reply", ['reply' => 'Hello'])->assertOk();
        $this->assertSame("Reply to ticket #{$id} of customer Ann (#{$this->ann->id}) sent.", $this->adminLine());
    }

    public function test_servers(): void
    {
        $this->as($this->ann)->getJson("/api/servers/{$this->server->id}/panel")->assertOk();
        $this->assertSame('Panel of server my-shop (192.0.2.10) opened.', $this->customerLine());
        $this->deleteJson("/api/servers/{$this->server->id}")->assertOk();
        $this->assertSame('Server my-shop (192.0.2.10) deleted.', $this->customerLine());

        $failed = Server::factory()->create(['user_id' => $this->ann->id, 'name' => 'blog', 'ip' => '8.8.8.8', 'agent_status' => 'installing', 'sa_server_id' => null]);
        app(ServerCreation::class)->failed($failed, 'SECRET reason of the cloud account');
        $this->assertSame('Server blog could not be created.', $this->customerLine());
        $this->deleteJson("/api/servers/{$failed->id}")->assertOk();
        $this->assertSame('Server blog deleted.', $this->customerLine());

        $unpaid = Server::factory()->create(['user_id' => $this->ann->id, 'name' => 'old', 'ip' => '192.0.2.11', 'agent_status' => '1', 'sa_server_id' => 3001, 'sa_id_updated' => true]);
        $subscription = Subscription::create(['user_id' => $this->ann->id, 'server_id' => $unpaid->id, 'plan_id' => $this->plan()->id, 'monthly_price' => 8]);
        $this->ann->update(['credits' => -1]);
        $this->ann->creditReminders()->create(['server_id' => $unpaid->id, 'subscription_id' => $subscription->id, 'started_at' => today()->subDays(10), 'due_at' => today()->subDays(4), 'end_at' => today()]);
        (new CreditReminder($this->ann->fresh()))->handle();
        $this->assertSame('Server old (192.0.2.11) deleted, because it was not paid in time.', $this->customerLine());
        $this->assertNull(Activity::latest('id')->value('ip'));
        $this->assertStringNotContainsString('SECRET', Activity::pluck('content')->implode(' '));
    }

    private function plan(): Plan
    {
        $cloud = CloudProvider::firstOrCreate(['provider' => 'vultr'], ['access_key' => 'CLOUD-SECRET', 'access_secret' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $cloud->id, 'region' => 'blr', 'ram' => '1024', 'disk' => '25', 'size_slug' => 'x', 'price_per_month' => 8])->save();

        return $plan;
    }

    public function test_a_payment_says_what_came_in_and_the_payment_companys_address_is_not_the_customers(): void
    {
        $pay = fn () => app(Settlement::class)->settle(Transaction::create(['user_id' => $this->ann->id, 'service' => 'x', 'base_amount' => 20, 'discount_amount' => 5, 'tax_amount' => 3, 'final_amount' => 18, 'payment_gateway' => 'Stripe', 'key' => uniqid(), 'status' => 2]), uniqid('p'));
        $pay();
        $this->assertSame('Payment of $18.00 received. $25.00 added to the credits.', $this->customerLine());
        $this->assertNull(Activity::latest('id')->value('ip'));
        $this->as($this->ann);
        $pay();
        $this->assertSame('127.0.0.1', Activity::latest('id')->value('ip'));
    }

    // ---- The administrator, and what the customer hears of it --------------

    public function test_an_account_changed_by_an_administrator_is_in_both_logs(): void
    {
        $who = "ustomer Ann (#{$this->ann->id})";
        $url = "/api/admin/users/{$this->ann->id}";
        $this->as($this->admin)->patchJson($url, $this->account())->assertOk();
        $this->assertSame([0, 0], [Activity::count(), AdminActivity::count()], 'saved without a change');

        $this->patchJson($url, $this->account(['credits' => 50, 'password' => 'New-Secret-2']))->assertOk();
        $this->assertSame("C{$who} changed: credits from $10.00 to $50.00, password.", $this->adminLine());
        $this->assertSame('Account changed: credits from $10.00 to $50.00, password (by an administrator).', $this->customerLine());
        $this->assertSame([null, '127.0.0.1'], [Activity::latest('id')->value('ip'), AdminActivity::latest('id')->value('ip')], "the customer does not get the administrator's address");

        $this->patchJson($url, $this->account(['credits' => 50, 'email' => 'new@example.com', 'email_verified_at' => false]))->assertOk();
        $this->assertSame('Account changed: email from ann@example.com to new@example.com, email address no longer confirmed (by an administrator).', $this->customerLine());

        $this->postJson("{$url}/status-update/banned", ['reason' => 'Spam'])->assertOk();
        $this->assertSame("C{$who} changed: status from active to banned. Reason: Spam", $this->adminLine());
        $this->assertSame('Account changed: status from active to banned (by an administrator).', $this->customerLine());

        $this->patchJson("{$url}/toggle-two-fa")->assertOk();
        $this->assertSame("Two-factor login of c{$who} switched on.", $this->adminLine());
        $this->assertSame('Two-factor login switched on (by an administrator).', $this->customerLine());

        $this->server->delete();
        $this->deleteJson($url)->assertOk();
        $this->assertSame("C{$who} deleted. Email address: new@example.com", $this->adminLine());

        $this->postJson('/api/admin/users', $this->account(['name' => 'Cem', 'email' => 'cem@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]))->assertOk();
        $cem = User::where('email', 'cem@example.com')->sole();
        $this->assertSame("Customer Cem (#{$cem->id}) created, with $10.00 credits.", $this->adminLine());
        $this->assertStringNotContainsString('Secret', Activity::pluck('content')->merge(AdminActivity::pluck('content'))->implode(' '));
    }

    public function test_credits_that_changed_while_the_form_was_open_stay(): void
    {
        $url = "/api/admin/users/{$this->ann->id}";
        $credits = fn () => (float) $this->ann->fresh()->credits;
        // The form was opened with 10 credits. Then the customer pays 50, and an hour is charged.
        $this->ann->increment('credits', 49.984);

        $this->as($this->admin)->patchJson($url, $this->account(['credits' => 10, 'credits_shown' => 10, 'region_name' => 'Bremen']))->assertOk();
        $this->assertSame(59.984, $credits());
        $this->assertSame('Account changed: region from Berlin to Bremen (by an administrator).', $this->customerLine());

        // 5 more, and 5 less, than the form showed.
        $this->patchJson($url, $this->account(['credits' => 15, 'credits_shown' => 10, 'region_name' => 'Bremen']))->assertOk();
        $this->assertSame(64.984, $credits());
        $this->assertSame('Account changed: credits from $59.98 to $64.98 (by an administrator).', $this->customerLine());
        $this->patchJson($url, $this->account(['credits' => 5, 'credits_shown' => 10, 'region_name' => 'Bremen']))->assertOk();
        $this->assertSame(59.984, $credits());

        // The page before this change sends no "credits_shown".
        $this->patchJson($url, $this->account(['credits' => 7, 'region_name' => 'Bremen']))->assertOk();
        $this->assertSame(7.0, $credits());
        $this->patchJson($url, $this->account(['credits_shown' => 'x']))->assertStatus(422);
    }

    public function test_the_own_account_of_an_administrator(): void
    {
        $this->as($this->admin)->patchJson("/api/admin/users/{$this->admin->id}", $this->account(['name' => 'Raja', 'email' => $this->admin->email, 'is_admin' => true, 'credits' => 0]))->assertOk();
        $this->assertStringStartsWith("Administrator Raja (#{$this->admin->id}) changed: name from Ravi to Raja", $this->adminLine());
        $this->assertSame(0, Activity::count());
    }

    public function test_price_and_deletion_of_a_customers_server(): void
    {
        $subscription = Subscription::create(['user_id' => $this->ann->id, 'server_id' => $this->server->id, 'plan_id' => $this->plan()->id, 'monthly_price' => 8]);
        $url = "/api/admin/users/{$this->ann->id}/servers/{$this->server->id}/subscriptions/{$subscription->id}";
        $this->as($this->admin)->patchJson($url, ['amount' => 24])->assertOk();
        $this->assertSame("Server my-shop (192.0.2.10) of customer Ann (#{$this->ann->id}) changed: price per month from $8.00 to $24.00.", $this->adminLine());
        $this->assertSame('Server my-shop (192.0.2.10) changed: price per month from $8.00 to $24.00 (by an administrator).', $this->customerLine());
        $this->patchJson($url, ['amount' => 24])->assertOk();
        $this->assertSame(1, Activity::count());

        $this->deleteJson("/api/admin/servers/{$this->server->id}")->assertOk();
        $this->assertSame("Server my-shop (192.0.2.10) of customer Ann (#{$this->ann->id}) deleted.", $this->adminLine());
        $this->assertSame('Server my-shop (192.0.2.10) deleted (by an administrator).', $this->customerLine());
    }

    public function test_an_administrator_inside_a_customers_account_is_not_the_customer(): void
    {
        $token = $this->as($this->admin)->postJson("/api/admin/users/{$this->ann->id}/switch-account")->assertOk()->json('token');
        $this->assertSame("Opened the account of customer Ann (#{$this->ann->id}).", $this->adminLine());

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->patchJson('/api/user/confirmation-timer', ['confirmation_timer' => 3])->assertOk();
        $this->assertSame('Confirmation timer set to 3 seconds (by an administrator).', $this->customerLine());
        $this->assertNull(Activity::latest('id')->value('ip'));

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/user/switch-back-to-admin')->assertOk();
        $this->assertSame("Left the account of customer Ann (#{$this->ann->id}).", $this->adminLine());

        $this->app['auth']->forgetGuards();
        $own = $this->ann->createToken('auth_token')->plainTextToken;
        $this->withToken($own)->patchJson('/api/user/confirmation-timer', ['confirmation_timer' => 4])->assertOk();
        $this->assertSame('Confirmation timer set to 4 seconds.', $this->customerLine());
    }

    public function test_transactions(): void
    {
        $url = "/api/admin/users/{$this->ann->id}/transactions";
        $who = "customer Ann (#{$this->ann->id})";
        $data = ['service' => 'Credits', 'transaction_id' => 'pay_1', 'base_amount' => 20, 'discount_amount' => 0, 'tax_amount' => 0, 'final_amount' => 20, 'payment_gateway' => 'Stripe', 'status' => 2];
        $this->as($this->admin)->postJson($url, $data)->assertOk();
        $id = Transaction::sole()->id;
        $this->assertSame("Transaction #{$id} of {$who} created: $20.00, pending.", $this->adminLine());
        $this->patchJson("{$url}/{$id}", ['status' => 1] + $data)->assertOk();
        $this->assertSame("Transaction #{$id} of {$who} changed: status from pending to paid.", $this->adminLine());
        $this->deleteJson("{$url}/{$id}")->assertOk();
        $this->assertSame("Transaction #{$id} of {$who} deleted: $20.00, paid.", $this->adminLine());
    }

    public function test_the_settings_of_the_panel(): void
    {
        $this->as($this->admin);
        $cloud = $this->plan()->cloudProvider;

        $this->postJson("/api/admin/cloud-providers/{$cloud->id}/plans", ['region' => 'blr', 'plans' => [['slug' => 'big', 'is_visible' => true, 'name' => 'standard', 'cpu_core' => 2, 'ram_size_in_mb' => 4096, 'disk_size_in_gb' => 80, 'price' => 10, 'amount' => 20], ['slug' => 'x', 'is_visible' => false]]])->assertOk();
        $this->assertSame('Plans of Vultr in the location blr saved. On sale there now: 1.', $this->adminLine());
        $this->patchJson("/api/admin/cloud-providers/{$cloud->id}")->assertOk();
        $this->assertStringStartsWith('Vultr account switched ', $this->adminLine());
        $this->deleteJson("/api/admin/cloud-providers/{$cloud->id}")->assertOk();
        $this->assertSame('Vultr account removed.', $this->adminLine());

        $this->postJson('/api/admin/tax', ['tax' => ['default' => [['tax' => 19, 'label' => 'VAT']]]])->assertOk();
        $this->assertSame('Taxes saved. Tax rates now: 1.', $this->adminLine());

        $this->postJson('/api/admin/payments', ['provider' => 'Stripe', 'client_id' => 'pk_SECRET', 'client_secret' => 'sk_SECRET'])->assertOk();
        $this->assertSame('Settings of the payment company Stripe saved. It is switched on.', $this->adminLine());
        $this->patchJson('/api/admin/payments/'.Payment::sole()->id)->assertOk();
        $this->assertSame('Payment company Stripe switched off.', $this->adminLine());

        $links = ['terms_condition' => 'https://a.example', 'privacy_policy' => null, 'refund_policy' => 'https://c.example'];
        $this->postJson('/api/admin/links', $links)->assertOk();
        $this->assertSame('Links changed: terms and conditions, refund policy.', $this->adminLine());

        $promo = ['code' => 'save10', 'description' => 'x', 'usable' => 5, 'discount' => 10, 'customer_type' => 'all_customer'];
        $this->postJson('/api/admin/promo-codes', $promo)->assertOk();
        $this->assertSame('Promo code save10 created: 10% discount.', $this->adminLine());
        $promoUrl = '/api/admin/promo-codes/'.PromoCode::sole()->id;
        $this->patchJson($promoUrl, ['discount' => 15] + $promo)->assertOk();
        $this->assertSame('Promo code save10 changed: discount in % from 10 to 15.', $this->adminLine());
        $this->deleteJson($promoUrl)->assertOk();
        $this->assertSame('Promo code save10 deleted.', $this->adminLine());

        $events = [WebhookEvent::firstOrCreate(['type' => 'T1', 'action' => 'A'], ['name' => 'One'])->id, WebhookEvent::firstOrCreate(['type' => 'T2', 'action' => 'A'], ['name' => 'Two'])->id];
        $hook = ['name' => 'CRM', 'url' => 'https://crm.example/SECRET', 'secret' => 'SECRET', 'status' => true, 'event_ids' => [$events[0]]];
        $this->postJson('/api/admin/webhooks', $hook)->assertOk();
        $this->assertSame('Webhook CRM created.', $this->adminLine());
        $hookUrl = '/api/admin/webhooks/'.DB::table('webhooks')->value('id');
        $this->patchJson($hookUrl, ['url' => 'https://crm.example/SECRET2', 'secret' => 'SECRET2', 'event_ids' => $events] + $hook)->assertOk();
        $this->assertSame('Webhook CRM changed: address, secret, events.', $this->adminLine());
        $this->patchJson("{$hookUrl}/toggle")->assertOk();
        $this->assertSame('Webhook CRM switched off.', $this->adminLine());
        $this->deleteJson($hookUrl)->assertOk();
        $this->assertSame('Webhook CRM deleted.', $this->adminLine());

        $this->postJson('/api/admin/smtp', ['host' => 'smtp.example.com', 'port' => 587, 'username' => 'SECRET', 'password' => 'SECRET', 'from_name' => 'Hosting', 'from_email' => 'hi@example.com', 'encryption' => 'tls'])->assertOk();
        $this->assertSame('Email settings saved: server smtp.example.com, sender hi@example.com.', $this->adminLine());

        $this->patchJson('/api/admin/site-setting', ['sa_org_id' => 12, 'app_name' => 'Cloudly', 'tag_line' => 'x', 'color_code' => 'ff0000'])->assertOk();
        $this->assertSame('Site settings changed: name from Hosting to Cloudly, colour from 159C8C to ff0000.', $this->adminLine());

        $billing = ['name' => 'Hosting', 'email' => 'b@example.com', 'address' => 'Street', 'city' => 'Bonn', 'postal_code' => '53111', 'country' => 'Germany', 'country_code' => 'DE', 'region' => 'NRW', 'region_code' => 'NW', 'billing_mode' => 'prepaid', 'new_registration_free_credits' => 0, 'minimum_recharge_amount' => 5, 'due_days' => 6, 'retention_period' => 4, 'currency' => 'USD', 'currency_symbol' => '$'];
        $this->postJson('/api/admin/billing-details', $billing)->assertOk();
        $this->postJson('/api/admin/billing-details', ['due_days' => 3, 'minimum_recharge_amount' => 10] + $billing)->assertOk();
        $this->assertSame('Billing settings changed: smallest payment from $5.00 to $10.00, days to pay from 6 to 3.', $this->adminLine());

        $before = AdminActivity::count();
        $this->postJson('/api/admin/links', $links)->assertOk();
        $this->postJson('/api/admin/billing-details', ['due_days' => 3, 'minimum_recharge_amount' => 10] + $billing)->assertOk();
        $this->assertSame($before, AdminActivity::count(), 'saved without a change');

        $this->assertStringNotContainsString('SECRET', AdminActivity::pluck('content')->implode(' '));
    }

    public function test_a_line_that_cannot_be_saved_stops_nothing(): void
    {
        $ghost = new User(['name' => 'Ghost']);
        $ghost->id = 999999;
        ActivityLog::system($ghost, 'Account', 'Update', LogLine::of('x'));
        $this->assertSame(0, Activity::count());
    }
}
