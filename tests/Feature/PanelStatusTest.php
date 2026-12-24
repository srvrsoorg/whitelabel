<?php

namespace Tests\Feature;

use App\Models\Admin\SiteSetting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What a visitor may ask before signing in, and that a panel is only set up by `panel:setup`. */
class PanelStatusTest extends TestCase
{
    use RefreshDatabase;

    private function settings(): SiteSetting
    {
        return SiteSetting::create(['sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'x', 'color_code' => '2563eb']);
    }

    public function test_it_says_only_whether_the_panel_is_ready(): void
    {
        $this->getJson('/api/installation-steps')->assertOk()->assertExactJson(['site_setting' => false, 'smtp' => false]);
        $this->settings();
        $this->getJson('/api/installation-steps')->assertOk()->assertExactJson(['site_setting' => true, 'smtp' => false]);
    }

    #[DataProvider('noWay')]
    public function test_nobody_sets_it_up_from_the_browser(string $method, string $path): void
    {
        $this->json($method, '/api'.$path, ['host' => 'x', 'license_key' => 'x', 'domain' => 'x'])->assertNotFound();
        $this->assertSame(0, User::query()->count());
    }

    public static function noWay(): array
    {
        return [['GET', '/setup/database'], ['POST', '/setup/database'], ['POST', '/setup/verify'], ['POST', '/setup/register'],
            ['GET', '/setup/smtp'], ['POST', '/setup/smtp'], ['GET', '/setup/permission']];
    }

    public function test_the_public_settings_and_page_hold_no_password(): void
    {
        config(['database.redis.default.password' => 'redis-secret']);
        $this->settings();
        $this->withoutVite();

        $this->getJson('/api/site-setting')->assertOk()->assertJsonPath('app_name', 'Hosting')->assertJsonMissingPath('redis_password');
        $this->assertStringNotContainsString('redis-secret', $this->getJson('/api/site-setting')->getContent().$this->get('/')->assertOk()->getContent());
    }

    public function test_the_mail_settings_are_for_administrators(): void
    {
        $this->getJson('/api/admin/smtp')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));
        $this->assertContains($this->getJson('/api/admin/smtp')->status(), [401, 403]);
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $this->getJson('/api/admin/smtp')->assertOk();
    }

    public function test_saving_the_settings_needs_no_env_file(): void
    {
        Http::preventStrayRequests();
        $this->settings();
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));

        $this->patchJson('/api/admin/site-setting', ['sa_org_id' => 12, 'app_name' => 'Examplehost', 'color_code' => 'dc2626', 'tag_line' => 'x'])->assertOk();
        $saved = SiteSetting::query()->sole();
        $this->assertSame(['Examplehost', 'dc2626', '#DC2626'], [$saved->app_name, $saved->color_code, $saved->color_palette[500]]);
        $this->assertCount(11, $saved->color_palette);

        (new AppServiceProvider($this->app))->boot();
        $this->assertSame('Examplehost', config('app.title'));
    }
}
