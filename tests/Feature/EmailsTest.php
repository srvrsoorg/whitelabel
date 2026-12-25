<?php

namespace Tests\Feature;

use App\Enums\RemovalReason;
use App\Jobs\Subscription\CreditReminder as ReminderJob;
use App\Mail\Admin\Server\MachineStillRunning;
use App\Mail\Admin\Server\ServerNotDeleted;
use App\Mail\Admin\Server\ServerUpgradeFailed;
use App\Mail\Admin\Ticket\CustomerReplied;
use App\Mail\Admin\Ticket\NotifyTicketCreated;
use App\Mail\Server\ServerCreated;
use App\Mail\Server\ServerCreationFailed;
use App\Mail\Server\ServerNotUpgraded;
use App\Mail\Server\ServerUpgraded;
use App\Mail\Transaction\TransactionSuccessful;
use App\Mail\User\AutoRechargeFailed;
use App\Mail\User\CreditReminder\CreditReminder;
use App\Mail\User\CreditReminder\SecondCreditReminderMail;
use App\Mail\User\CreditReminder\ServerDeletionMail;
use App\Mail\User\EmailVerification;
use App\Mail\User\PasswordChanged;
use App\Mail\User\PasswordResetLink;
use App\Mail\User\SendTestMail;
use App\Mail\User\SendWalletReminder;
use App\Mail\User\TfaBackupCode;
use App\Mail\User\Ticket\TicketAnswered;
use App\Mail\User\TwoFactorAuthentication;
use App\Models\Admin\BillingDetail;
use App\Models\Server\Server;
use App\Models\Server\ServerInstance;
use App\Models\Server\ServerUpgrade;
use App\Models\Server\Subscription;
use App\Models\User;
use App\Services\Branding\ButtonColor;
use App\Services\Central\CentralException;
use App\Services\Server\ServerRemoval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Every email a reseller's customers and administrators get: under the reseller's name, true, and safe. */
class EmailsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-10 10:00:00');
        config(['app.title' => 'Demo Hosting', 'currency.default' => 'USD', 'currency.locale' => 'en-US']);
        view()->share('brandButton', ButtonColor::for('159C8C'));
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'USD', 'currency_symbol' => '$']);
        $this->user = User::factory()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'credits' => -3.2, 'reminder_minimum_credit' => 25, 'country_code' => 'US', 'password' => bcrypt('Secret-123')])->refresh();
        $this->server = Server::factory()->create(['user_id' => $this->user->id, 'name' => 'my-shop', 'ip' => '192.0.2.10', 'provider_name' => 'vultr']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reminder(string $end, ?Server $server = null): void
    {
        $server ??= $this->server;
        $plan = DB::table('plans')->value('id');
        if ($plan === null) {
            $provider = DB::table('cloud_providers')->insertGetId(['provider' => 'vultr', 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x']);
            $plan = DB::table('plans')->insertGetId(['provider_id' => $provider, 'region' => 'x', 'ram' => '1', 'disk' => '1', 'size_slug' => 'x']);
        }
        $subscription = Subscription::create(['user_id' => $this->user->id, 'server_id' => $server->id, 'plan_id' => $plan, 'monthly_price' => 12]);
        $this->user->creditReminders()->create(['server_id' => $server->id, 'subscription_id' => $subscription->id, 'started_at' => '2026-06-10 10:00:00', 'due_at' => '2026-06-16 10:00:00', 'end_at' => $end]);
    }

    /** @return array<string, array{Mailable, string, list<string>}> name => [mail, subject, what it must say] */
    private function all(): array
    {
        $this->reminder('2026-06-20 10:00:00');
        $admin = User::factory()->create(['name' => 'Ravi', 'role' => 'administrator']);
        $ticket = $this->user->tickets()->create(['title' => 'My domain', 'department' => 'Technical']);
        $question = $ticket->replies()->create(['reply' => "Hello,\nhow do I add it?"]);
        $code = $this->user->twoFa()->create(['token' => 'a1B2c3', 'mail_limit' => now(), 'expires_at' => now()->addMinutes(5)]);
        $this->user->backupCodes()->create(['backup_code' => 'abcd-1234']);
        $this->user->backupCodes()->create(['backup_code' => 'efgh-5678', 'used' => true]);
        $payment = $this->user->transactions()->create(['key' => 'KEY1', 'service' => 'Add wallet credits.', 'base_amount' => 17.5, 'discount_amount' => 2.5, 'tax_amount' => 3.15, 'final_amount' => 20.65, 'status' => 1, 'payment_gateway' => 'Stripe', 'transaction_id' => 'cs_1']);

        return [
            'verify' => [new EmailVerification($this->user, 'TOK'), 'Confirm your email address for Demo Hosting', [url('/verify/TOK')]],
            'reset' => [new PasswordResetLink($this->user, 'TOK'), 'Reset your password for Demo Hosting', [url('/reset-password/TOK'), '60 minutes and only once']],
            'password changed' => [new PasswordChanged($this->user, '192.0.2.99'), 'Your password for Demo Hosting was changed', ['10 June 2026', '192.0.2.99', url('/forgot-password')]],
            'password changed by admin' => [new PasswordChanged($this->user), 'Your password for Demo Hosting was changed', ['An administrator of Demo Hosting has set a new password']],
            'login code' => [new TwoFactorAuthentication($this->user, $code->fresh(), '192.0.2.99', 'Firefox on Linux'), 'Your login code for Demo Hosting', ['a1B2c3', '5 minutes and only once', 'Firefox on Linux', '192.0.2.99']],
            'backup codes' => [new TfaBackupCode($this->user->name, $this->user->backupCodes()->get()), 'Your backup codes for Demo Hosting', ['abcd-1234', 'Not used yet', 'Already used']],
            'server ready' => [new ServerCreated($this->server), 'Your server "my-shop" is ready', ['192.0.2.10', "don't need a password"]],
            'server failed' => [new ServerCreationFailed($this->server, 'The disk is full.'), 'Your server "my-shop" could not be created', ['The disk is full.', 'You were not charged']],
            'payment' => [new TransactionSuccessful($payment->fresh()), 'Payment received: $20.65', ['$20.65', '$20.00', '$3.15', 'Stripe', 'cs_1', url('/billing/transactions/KEY1')]],
            'recharge failed' => [new AutoRechargeFailed($this->user, 'Your card was declined.'), 'Auto recharge failed on Demo Hosting', ['Your card was declined.', '-$3.20', url('/billing/auto-recharge')]],
            'low credits' => [new SendWalletReminder(tap($this->user->replicate(), fn ($u) => $u->id = $this->user->id)->setAttribute('credits', 20), 20), 'Your credits are low: $20.00', ['$25.00', '$20.00', 'about <strong', '50 days']],
            'please pay' => [new CreditReminder($this->user), 'Please add credits: your balance is -$3.20', ['16 June 2026', 'my-shop', '20 June 2026', 'still running']],
            'last reminder' => [new SecondCreditReminderMail($this->user), 'Your servers will be deleted on 20 June 2026', ['-$3.20', 'my-shop', '20 June 2026', 'cannot be restored']],
            'deleted' => [new ServerDeletionMail($this->user, [['name' => 'my-shop', 'ip' => '192.0.2.10']]), 'Your server was deleted', ['my-shop', '-$3.20', 'Your account is still there']],
            'machine still running' => [new MachineStillRunning($admin, $this->user, $this->server, new ServerInstance(['name' => 'my-shop-x1', 'instance_id' => '4711', 'region' => 'blr']), RemovalReason::UNPAID, 'Rate limit reached.'), 'Your customer\'s server "my-shop" may still be running at Vultr', ['This is about a server of your customer', 'has not paid', 'Rate limit reached.', 'ann@example.com', '-$3.20', '192.0.2.10', '4711', 'Check the balance', url("/admin/users/{$this->user->id}")]],
            'unpaid server not deleted' => [new ServerNotDeleted($admin, $this->user, $this->server, 'No answer.'), 'Your customer\'s unpaid server "my-shop" could not be deleted', ['Your customer', 'No answer.', '192.0.2.10', '-$3.20', 'on two days', url("/admin/server/{$this->server->id}/details")]],
            'upgrade failed' => [new ServerUpgradeFailed($admin, $this->failedUpgrade(), true), 'The upgrade of your customer\'s server "my-shop" failed', ['Your customer', 'ann@example.com', 'Limit reached.', '192.0.2.10', '$10.00 per month', url("/admin/server/{$this->server->id}/details")]],
            'upgraded' => [new ServerUpgraded($this->failedUpgrade()), 'Your server "my-shop" has its new plan', ['192.0.2.10', '$10.00 per month', '$20.00 per month', 'from now on']],
            'not upgraded' => [new ServerNotUpgraded($this->failedUpgrade(), true), 'The upgrade of your server "my-shop" did not work', ['192.0.2.10', '$10.00 per month', 'old plan']],
            'test' => [new SendTestMail($this->user), 'Test email from Demo Hosting', ['your email settings work']],
            'ticket answered' => [new TicketAnswered($question), "New answer to your ticket #{$ticket->id}", ['My domain', url("/tickets/{$ticket->id}")]],
            'ticket new' => [new NotifyTicketCreated($admin, $ticket), "New ticket #{$ticket->id}: My domain", ['Ann', 'how do I add it?', url("/admin/tickets/{$ticket->id}")]],
            'ticket reply' => [new CustomerReplied($admin, $question), "New reply on ticket #{$ticket->id}", ['Ann', 'how do I add it?']],
        ];
    }

    private function failedUpgrade(): ServerUpgrade
    {
        return ServerUpgrade::create(['server_id' => $this->server->id, 'to_plan_id' => 1, 'old_price' => 10, 'new_price' => 20, 'status' => ServerUpgrade::FAILED, 'error' => 'Limit reached.']);
    }

    public function test_every_email(): void
    {
        $classes = [];
        foreach ($this->all() as $name => [$mail, $subject, $texts]) {
            $classes[] = $mail::class;
            $mail->assertHasSubject($subject);
            $html = $mail->render();
            foreach ($texts as $text) {
                $this->assertStringContainsString($text, $html, $name);
            }
            $this->assertMatchesRegularExpression('/Hello (Ann|Ravi),/', $html, $name);
            $this->assertStringContainsString('>Demo Hosting</a></p>', $html, "$name: the reseller signs");
            foreach (['ServerAvatar', 'Whitelabel', 'deactivated', '{{', '| **', '@if', '@end'] as $never) {
                $this->assertStringNotContainsString($never, $html, "$name: $never");
            }
            if (str_contains($html, 'class="button"')) {
                $this->assertStringContainsString('background-color: #159c8c', $html, "$name: the brand's colour");
            }
        }

        // A new email class must be added above.
        $files = array_filter(iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Mail'), \FilesystemIterator::SKIP_DOTS))), 'is_file');
        $this->assertCount(count($files), array_unique($classes));
    }

    /** Also when it is sent while somebody uses the pages in another language. */
    public function test_every_email_is_english_in_every_language(): void
    {
        foreach ($this->all() as $name => [$mail, $subject]) {
            $english = (clone $mail)->render();
            foreach (config('app.languages') as $language) {
                app()->setLocale($language);
                $this->assertSame($english, (clone $mail)->render(), "{$name} in {$language}");
                (clone $mail)->assertHasSubject($subject);
            }
            app()->setLocale('en');
        }
    }

    public function test_the_words_of_strangers_stay_text(): void
    {
        $admin = User::factory()->create(['role' => 'administrator']);
        $bad = '[Click](https://bad.example) ![p](https://bad.example/p) <img src="https://bad.example/i">';
        $ticket = $this->user->tickets()->create(['title' => 'x', 'department' => $bad]);
        $ticket->replies()->create(['reply' => $bad]);
        $code = $this->user->twoFa()->create(['token' => 'a1B2c3', 'mail_limit' => now(), 'expires_at' => now()->addMinutes(5)]);

        foreach ([new NotifyTicketCreated($admin, $ticket), new TwoFactorAuthentication($this->user, $code, '192.0.2.9', $bad.' | a | b'), new AutoRechargeFailed($this->user, $bad)] as $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('bad.example', $html);
            $this->assertDoesNotMatchRegularExpression('/<(a|img)\b[^>]*bad\.example/', $html, $mail::class);
        }
    }

    public function test_the_button_can_be_read_in_every_brand_colour(): void
    {
        $this->assertSame(['background' => '#159c8c', 'text' => '#ffffff'], ButtonColor::for('159C8C'));
        $this->assertSame(['background' => '#ffee00', 'text' => '#1a202c'], ButtonColor::for('#fe0'));
        $this->assertSame(['background' => '#ffffff', 'text' => '#1a202c'], ButtonColor::for('FFFFFF'));
        foreach ([null, '', 'red', '12345'] as $none) {
            $this->assertSame(['background' => ButtonColor::DEFAULT, 'text' => '#ffffff'], ButtonColor::for($none));
        }
    }

    public function test_no_reminder_after_the_customer_has_paid(): void
    {
        $this->reminder('2026-06-20 10:00:00');
        [$first, $last] = [new CreditReminder($this->user), new SecondCreditReminderMail($this->user)];
        $this->user->creditReminders()->delete();

        Mail::to($this->user)->send($first);
        Mail::to($this->user)->send($last);

        $this->assertCount(0, Mail::getSymfonyTransport()->messages());
    }

    /** The email names what is really gone. */
    public function test_the_deletion_email_names_only_deleted_servers(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-06-20 08:00:00');
        $this->reminder('2026-06-20 10:00:00');
        $this->reminder('2026-06-20 10:00:00', Server::factory()->create(['user_id' => $this->user->id, 'name' => 'stays']));
        $this->mock(ServerRemoval::class)->shouldReceive('remove')->andReturnUsing(function (Server $server): void {
            if ($server->name === 'stays') {
                throw CentralException::notLinked();
            }
            $server->delete();
        });

        (new ReminderJob($this->user))->handle();

        $html = Mail::queued(ServerDeletionMail::class)->sole()->render();
        $this->assertStringContainsString('my-shop', $html);
        $this->assertStringNotContainsString('stays', $html);
    }

    public function test_a_changed_password_is_told(): void
    {
        Mail::fake();
        Sanctum::actingAs($this->user);
        $this->patchJson('/api/user/change-password', ['current_password' => 'Secret-123', 'new_password' => 'Another-456', 'new_password_confirmation' => 'Another-456'])->assertOk();
        Mail::assertQueued(PasswordChanged::class, fn (PasswordChanged $mail) => $mail->hasTo('ann@example.com') && str_contains($mail->render(), '127.0.0.1'));

        DB::table('password_resets')->insert(['email' => 'ann@example.com', 'token' => 'link', 'created_at' => now()]);
        $this->postJson('/api/reset-password', ['token' => 'link', 'password' => 'Third-7890', 'password_confirmation' => 'Third-7890'])->assertOk();
        Mail::assertQueued(PasswordChanged::class, 2);

        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $data = ['name' => 'Ann', 'email' => 'ann@example.com', 'email_verified_at' => true, 'credits' => 1, 'is_admin' => false, 'country_name' => 'x', 'country_code' => 'IN', 'region_name' => 'x', 'region_code' => 'GJ', 'status' => 'active', 'timezone' => 'UTC'];
        $this->patchJson("/api/admin/users/{$this->user->id}", $data)->assertOk();
        Mail::assertQueued(PasswordChanged::class, 2);
        $this->patchJson("/api/admin/users/{$this->user->id}", $data + ['password' => 'Fourth-123'])->assertOk();
        Mail::assertQueued(PasswordChanged::class, 3);
        $this->assertStringContainsString('An administrator', Mail::queued(PasswordChanged::class)->last()->render());
    }
}
