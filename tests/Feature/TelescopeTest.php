<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Telescope\Contracts\EntriesRepository;
use Laravel\Telescope\Telescope;
use RuntimeException;
use Tests\TestCase;

/** The administrators' error page. It may show what failed, never a key or a password. */
class TelescopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        putenv('TELESCOPE_ENABLED=true');
        $_ENV['TELESCOPE_ENABLED'] = $_SERVER['TELESCOPE_ENABLED'] = 'true';
        // Static: the filters of the tests before belong to apps that are gone.
        Telescope::$filterUsing = [];
        parent::setUp();
    }

    protected function tearDown(): void
    {
        Telescope::stopRecording();
        Telescope::flushEntries();
        Telescope::$filterUsing = [];
        putenv('TELESCOPE_ENABLED=false');
        $_ENV['TELESCOPE_ENABLED'] = $_SERVER['TELESCOPE_ENABLED'] = 'false';
        parent::tearDown();
    }

    public function test_a_failed_request_is_kept_without_its_secrets(): void
    {
        Route::post('/api/fails', fn () => throw new RuntimeException('Something broke.'));
        $secrets = ['client_id', 'client_secret', 'access_key', 'access_secret', 'license_key', 'secret', 'password', 'current_password', 'new_password', 'code', 'login_token', 'linode_root_password'];
        Telescope::startRecording(false);

        $this->withToken('TopSecretToken')->postJson('/api/fails', array_fill_keys($secrets, 'TopSecretValue') + ['provider' => 'Stripe'])->assertStatus(500);
        Telescope::store(app(EntriesRepository::class));

        $request = DB::table('telescope_entries')->where('type', 'request')->sole()->content;
        $this->assertStringContainsString('Stripe', $request);
        $this->assertStringNotContainsString('TopSecret', $request);
        $this->assertStringContainsString('Something broke.', DB::table('telescope_entries')->where('type', 'exception')->sole()->content);
    }

    public function test_the_page_is_for_administrators(): void
    {
        $this->get('/whitelabel/telescope')->assertRedirect();
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get('/whitelabel/telescope')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'administrator']))->get('/whitelabel/telescope')->assertOk();
    }
}
