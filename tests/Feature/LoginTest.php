<?php

namespace Tests\Feature;

use App\Mail\User\PasswordResetLink;
use App\Mail\User\TwoFactorAuthentication;
use App\Models\Admin\Smtp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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
    private function forgetGuard(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->app['session']->flush();
    }

    public function test_login_gives_a_token_that_works_until_logout(): void
    {
        $token = $this->login()->assertOk()->json('token');
        $this->forgetGuard();
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.email', 'ann@example.com')->assertJsonMissingPath('user.password');
        $this->withToken($token)->getJson('/api/user/logout')->assertOk();
        $this->forgetGuard();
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
        $this->forgetGuard();
        $this->login()->assertOk();
        $this->assertTrue(Hash::check('Secret-123', $this->user->fresh()->password));
    }

    public function test_a_banned_customer_cannot_log_in(): void
    {
        $this->user->update(['status' => 'banned']);
        $this->login()->assertStatus(500)->assertJsonMissingPath('token');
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
        $this->login()->assertOk()->assertJsonPath('token', null);
        Mail::assertQueued(TwoFactorAuthentication::class);
        $code = $this->user->twoFa()->value('token');
        $verify = fn (string $code) => $this->postJson('/api/two-fa/verify', ['email' => 'ann@example.com', 'code' => $code]);

        $verify('wrong1')->assertStatus(500);
        $this->assertNotEmpty($verify($code)->assertOk()->json('token'));
        $this->travel(2)->seconds();
        $verify($code)->assertStatus(500);
    }

    public function test_two_fa_with_an_app(): void
    {
        $token = $this->login()->json('token');
        $this->forgetGuard();
        $svg = $this->withToken($token)->getJson('/api/qr-code')->assertOk()->json('google2fa_url');
        $this->assertStringContainsString('<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="100" height="100"', $svg);
        $this->assertStringContainsString('<path', $svg);

        $app = new Google2FA;
        $secret = $this->user->fresh()->google2fa_secret;
        $this->assertSame(32, strlen($secret));
        $this->postJson('/api/toggle-google-twofa', ['verify_code' => '000000'])->assertStatus(400);
        $this->patchJson('/api/toggle-two-fa')->assertOk();
        $this->postJson('/api/toggle-google-twofa', ['verify_code' => $app->getCurrentOtp($secret)])->assertOk();

        $this->forgetGuard();
        $this->withoutToken();
        $this->login()->assertOk()->assertJsonPath('token', null);
        $verify = fn (string $code) => $this->postJson('/api/two-fa/verify', ['email' => 'ann@example.com', 'google_auth' => true, 'code' => $code]);
        $verify('000000')->assertStatus(500);
        $this->assertNotEmpty($verify($app->getCurrentOtp($secret))->assertOk()->json('token'));

        $backup = $this->user->backupCodes()->value('backup_code');
        $verify($backup)->assertOk();
        $verify($backup)->assertStatus(500);
    }
}
