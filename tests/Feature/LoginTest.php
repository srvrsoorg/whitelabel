<?php

namespace Tests\Feature;

use App\Mail\User\EmailVerification;
use App\Mail\User\PasswordResetLink;
use App\Mail\User\TwoFactorAuthentication;
use App\Models\Admin\Smtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = User::factory()->create(['email' => 'ann@example.com', 'password' => bcrypt('Secret-123')]);
    }

    private function login(string $password = 'Secret-123')
    {
        return $this->postJson('/api/login', ['email' => 'ann@example.com', 'password' => $password]);
    }

    /** The next request starts like one of a new browser: one test shares guard and session. */
    private function newBrowser(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->app['session']->flush();
    }

    public function test_login_gives_a_token_that_works_until_logout(): void
    {
        $token = $this->login()->assertOk()->json('token');
        $this->newBrowser();
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.email', 'ann@example.com')->assertJsonMissingPath('user.password');
        $this->withToken($token)->getJson('/api/user/logout')->assertOk();
        $this->newBrowser();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_a_wrong_password_and_no_token_are_refused(): void
    {
        $this->login('Wrong-1234')->assertStatus(500)->assertJsonMissingPath('token');
        $this->getJson('/api/me')->assertUnauthorized();
    }

    /** Hashes of version 7 have 10 rounds; Laravel may write a new one at login. */
    public function test_an_old_password_works_again_and_again(): void
    {
        DB::table('users')->where('id', $this->user->id)->update(['password' => password_hash('Secret-123', PASSWORD_BCRYPT, ['cost' => 5])]);

        $this->login()->assertOk();
        $this->newBrowser();
        $this->login()->assertOk();
        $this->assertTrue(Hash::check('Secret-123', $this->user->fresh()->password));
    }

    public function test_a_banned_customer_cannot_log_in(): void
    {
        $this->user->update(['status' => 'banned']);
        $this->login()->assertForbidden()->assertJsonPath('message', 'Your account is suspended.')->assertJsonMissingPath('token');
    }

    public function test_password_reset_ends_every_session(): void
    {
        Smtp::forceCreate(['host' => 'x', 'port' => 25, 'encryption' => 'tls', 'username' => 'x', 'password' => 'x', 'from_email' => 'a@example.com', 'from_name' => 'x']);
        $this->user->createToken('auth_token');
        $this->postJson('/api/forgot-password', ['email' => 'ann@example.com'])->assertOk();
        Mail::assertSent(PasswordResetLink::class);
        $token = DB::table('password_resets')->value('token');

        $this->postJson('/api/reset-password', ['token' => $token, 'password' => 'Another-456', 'password_confirmation' => 'Another-456'])->assertOk();

        $this->assertSame(0, $this->user->tokens()->count());
        $this->login()->assertStatus(500);
        $this->login('Another-456')->assertOk();
        $this->postJson('/api/reset-password', ['token' => $token, 'password' => 'Third-7890', 'password_confirmation' => 'Third-7890'])->assertNotFound();
    }

    public function test_two_fa_by_mail(): void
    {
        $this->user->update(['two_fa_enable' => true]);
        $first = $this->login()->assertOk()->assertJsonPath('token', null);
        $this->assertSame(['name', 'email', 'avatar', 'two_fa_enable', 'google2fa_enable'], array_keys($first->json('user')));
        Mail::assertQueued(TwoFactorAuthentication::class);
        $code = $this->user->twoFa()->value('token');

        $this->verify($first->json('login_token'), 'wrong1')->assertStatus(500);
        $token = $this->verify($first->json('login_token'), $code)->assertOk()->json('token');
        $this->newBrowser();
        $this->withToken($token)->getJson('/api/me')->assertOk();

        // Pass and code count once.
        $this->newBrowser();
        $this->withoutToken()->verify($first->json('login_token'), $code)->assertUnauthorized();
        $this->travel(2)->seconds();
        $this->verify($this->login()->json('login_token'), $code)->assertStatus(500);
    }

    public function test_two_fa_with_an_app(): void
    {
        $token = $this->login()->json('token');
        $this->newBrowser();
        $svg = $this->withToken($token)->getJson('/api/qr-code')->assertOk()->json('google2fa_url');
        $this->assertStringContainsString('<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="100" height="100"', $svg);
        $this->assertStringContainsString('<path', $svg);

        $app = new Google2FA;
        $secret = $this->user->fresh()->google2fa_secret;
        $this->assertSame(32, strlen($secret));
        $this->postJson('/api/toggle-google-twofa', ['verify_code' => '000000'])->assertStatus(400);
        $this->patchJson('/api/toggle-two-fa')->assertOk();
        $this->postJson('/api/toggle-google-twofa', ['verify_code' => $app->getCurrentOtp($secret)])->assertOk();

        $this->newBrowser();
        $this->withoutToken();
        $pass = $this->login()->assertOk()->assertJsonPath('token', null)->json('login_token');
        $this->verify($pass, '000000')->assertStatus(500);
        $this->assertNotEmpty($this->verify($pass, $app->getCurrentOtp($secret))->assertOk()->json('token'));

        $backup = $this->user->backupCodes()->value('backup_code');
        $this->verify($this->login()->json('login_token'), $backup)->assertOk();
        $this->travel(5)->seconds();
        $this->verify($this->login()->json('login_token'), $backup)->assertStatus(500);
    }

    private function verify(?string $pass, string $code)
    {
        return $this->postJson('/api/two-fa/verify', ['login_token' => $pass, 'code' => $code, 'email' => 'ann@example.com', 'google_auth' => true]);
    }

    /** With 2FA of the app; returns the right code. */
    private function withApp(?User $user = null): string
    {
        $secret = (new Google2FA)->generateSecretKey(32);
        ($user ?? $this->user)->update(['two_fa_enable' => true, 'google2fa_enable' => true, 'google2fa_secret' => $secret]);

        return (new Google2FA)->getCurrentOtp($secret);
    }

    public function test_a_right_code_without_the_password_opens_nothing(): void
    {
        $code = $this->withApp();
        foreach ([null, '', 'made-up', str_repeat('a', 64)] as $pass) {
            $this->verify($pass, $code)->assertUnauthorized();
        }
        $this->postJson('/api/two-fa/resend', ['email' => 'ann@example.com'])->assertUnauthorized();
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_the_pass_ends_after_ten_minutes_and_with_a_new_password(): void
    {
        $this->withApp();
        $now = fn () => (new Google2FA)->getCurrentOtp($this->user->fresh()->google2fa_secret);
        $pass = $this->login()->json('login_token');
        $this->travel(11)->minutes();
        $this->verify($pass, $now())->assertUnauthorized();

        $pass = $this->login()->json('login_token');
        $this->user->update(['password' => bcrypt('Changed-123')]);
        $this->verify($pass, $now())->assertUnauthorized();
    }

    public function test_a_pass_is_for_its_own_account(): void
    {
        $this->withApp();
        $bob = User::factory()->create(['email' => 'bob@example.com', 'password' => bcrypt('Secret-123')]);
        $bobsCode = $this->withApp($bob);

        $this->verify($this->login()->json('login_token'), $bobsCode)->assertStatus(500);
        $this->assertSame(0, $bob->tokens()->count() + $this->user->tokens()->count());
    }

    public function test_five_wrong_passwords_then_a_minute_of_waiting(): void
    {
        foreach (range(1, 5) as $ignored) {
            $this->login('Wrong-1234')->assertStatus(500);
        }
        $this->login()->assertStatus(429)->assertHeader('Retry-After');
        // Another customer, and the owner from another address, are not stopped.
        User::factory()->create(['email' => 'bob@example.com', 'password' => bcrypt('Secret-123')]);
        $this->postJson('/api/login', ['email' => 'bob@example.com', 'password' => 'Secret-123'])->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9'])->login()->assertOk();

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->login()->assertOk();
    }

    public function test_many_addresses_together_get_twenty_tries(): void
    {
        foreach (range(1, 20) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.$i"])->login('Wrong-1234')->assertStatus(500);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.99'])->login('Wrong-1234')->assertStatus(429);
    }

    public function test_right_passwords_are_not_counted(): void
    {
        foreach (range(1, 8) as $ignored) {
            $this->login()->assertOk();
        }
    }

    public function test_five_wrong_codes_then_waiting_and_fifty_a_day(): void
    {
        $this->withApp();
        $wrong = 0;
        while ($wrong < 50) {
            $pass = $this->login()->json('login_token');
            foreach (range(1, 5) as $ignored) {
                $this->verify($pass, 'wrong1')->assertStatus(500);
                $wrong++;
            }
            $this->verify($pass, 'wrong1')->assertStatus(429);
            $this->travel(61)->seconds();
        }
        $right = (new Google2FA)->getCurrentOtp($this->user->fresh()->google2fa_secret);
        $this->verify($this->login()->json('login_token'), $right)->assertStatus(429);
        $this->travel(1)->days();
        $this->verify($this->login()->json('login_token'), (new Google2FA)->getCurrentOtp($this->user->fresh()->google2fa_secret))->assertOk();
    }

    public function test_a_blocked_customer_is_stopped_at_every_step(): void
    {
        $code = $this->withApp();
        $pass = $this->login()->json('login_token');
        $token = $this->user->createToken('auth_token')->plainTextToken;
        foreach (['banned', 'locked'] as $status) {
            $this->user->update(['status' => $status]);
            $this->verify($pass, $code)->assertUnauthorized();
            $this->login()->assertForbidden()->assertJsonMissingPath('login_token');
            $this->newBrowser();
            $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
            $this->withoutToken();
        }

        // An old link of the registration does not open the account again.
        $this->user->metas()->create(['name' => 'verification_token', 'value' => 'old-link']);
        $this->getJson('/api/verify/old-link')->assertOk();
        $this->assertSame('locked', $this->user->fresh()->status);
    }

    public function test_a_new_link_is_only_promised_when_an_email_can_be_sent(): void
    {
        $new = User::factory()->create(['email' => 'new@example.com', 'email_verified_at' => null, 'status' => 'pending']);
        $new->metas()->create(['name' => 'verification_token', 'value' => 'first-link']);
        Sanctum::actingAs($new);

        $this->getJson('/api/user/resend-verification-link')->assertStatus(500)->assertJsonPath('message', "Emails can't be sent at the moment. Please try again later.");
        Mail::assertNothingQueued();
        // The link of the first email, if there was one, still works.
        $this->assertSame('first-link', $new->metas()->where('name', 'verification_token')->value('value'));

        Smtp::forceCreate(['host' => 'x', 'port' => 25, 'encryption' => 'tls', 'username' => 'x', 'password' => 'x', 'from_name' => 'x', 'from_email' => 'x@example.com']);
        $this->getJson('/api/user/resend-verification-link')->assertOk()->assertJsonPath('message', 'We have sent you a new link. Please check your email.');
        $link = $new->metas()->where('name', 'verification_token')->value('value');
        $this->assertNotSame('first-link', $link);
        Mail::assertQueued(EmailVerification::class, fn (EmailVerification $mail) => $mail->hasTo('new@example.com'));
        Mail::assertQueuedCount(1);
    }

    public function test_the_registration_link_activates_a_new_account(): void
    {
        $this->user->update(['status' => 'pending', 'email_verified_at' => null]);
        $this->user->metas()->create(['name' => 'verification_token', 'value' => 'link']);
        $this->getJson('/api/verify/link')->assertOk();
        $this->assertSame('active', $this->user->fresh()->status);
    }

    public function test_a_reset_link_ends_after_an_hour(): void
    {
        DB::table('password_resets')->insert(['email' => 'ann@example.com', 'token' => 'link', 'created_at' => now()]);
        $reset = fn () => $this->postJson('/api/reset-password', ['token' => 'link', 'password' => 'Another-456', 'password_confirmation' => 'Another-456']);

        $this->travel(61)->minutes();
        $reset()->assertNotFound();
        $this->login()->assertOk();
        $this->travelBack();
        $this->travel(59)->minutes();
        $reset()->assertOk();
    }

    public function test_a_new_password_ends_the_other_logins(): void
    {
        [$here, $there] = [$this->user->createToken('auth_token')->plainTextToken, $this->user->createToken('auth_token')->plainTextToken];
        $me = function (string $token) {
            $this->newBrowser();

            return $this->withToken($token)->getJson('/api/me')->status();
        };

        $this->newBrowser();
        $this->withToken($here)->patchJson('/api/user/change-password', ['current_password' => 'Secret-123', 'new_password' => 'Another-456', 'new_password_confirmation' => 'Another-456'])->assertOk();

        $this->assertSame([200, 401], [$me($here), $me($there)]);
    }

    public function test_a_login_ends_after_thirty_days_without_use(): void
    {
        $token = $this->login()->json('token');
        $me = function () use ($token) {
            $this->newBrowser();

            return $this->withToken($token)->getJson('/api/me')->status();
        };

        $this->travel(29)->days();
        $this->assertSame(200, $me());
        $this->travel(29)->days();
        $this->assertSame(200, $me());
        $this->travel(31)->days();
        $this->assertSame(401, $me());
    }

    public function test_the_queue_monitor_login_is_for_administrators_with_their_code(): void
    {
        $open = function (array $input = []) {
            $this->newBrowser();
            $answer = $this->post('/whitelabel/login', $input + ['email' => 'ann@example.com', 'password' => 'Secret-123']);

            return auth('web')->check() && $answer->assertRedirect('/whitelabel');
        };

        $this->assertFalse($open());
        $this->user->update(['role' => 'administrator']);
        $this->assertNotFalse($open());
        $this->assertFalse($open(['password' => 'Wrong-1234']));
        $code = $this->withApp();
        $this->assertFalse($open());
        $this->assertFalse($open(['code' => '000000']));
        $this->assertNotFalse($open(['code' => $code]));
        $this->user->update(['status' => 'locked']);
        $this->assertFalse($open(['code' => $code]));
        $this->get('/whitelabel/login')->assertOk()->assertSee('Verification Code')->assertDontSee('Remember Me');
    }
}
