<?php

namespace Tests\Feature;

use App\Mail\User\SendTestMail;
use App\Models\Admin\AdminActivity;
use App\Models\Admin\BasicDetail;
use App\Models\Admin\SiteSetting;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Branding\BrandFile;
use App\Services\Branding\ColorPalette;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The reseller's Whitelabel copied from ServerAvatar, and the pictures for the dark theme. */
class BrandTest extends TestCase
{
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path d="M0 0h1v1z"/></svg>';

    /** @var array<string, mixed>|null what Central says about the brand */
    private ?array $brand = ['name' => 'RaviCloud', 'title' => 'x', 'tag_line' => 'Fast servers', 'color' => '1a2b3c', 'images' => ['logo', 'logo_dark', 'icon', 'favicon']];

    /** @var array<string, string|int> image => its bytes, or a status */
    private array $files = [];

    /** @var int|null a status for everything; null: no trouble; 0: no connection */
    private ?int $trouble = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.serveravatar' => 'https://central.test']);
        Storage::fake('public');
        BasicDetail::create(['key' => 'license_key', 'value' => 'KEY']);
        SiteSetting::create(['sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'Server hosting', 'color_code' => '159C8C', 'header' => 'OWN']);
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $this->files = ['logo' => self::png(3), 'logo_dark' => self::SVG, 'icon' => self::png(1), 'favicon' => self::png(2)];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer KEY'));
            $path = str_replace('https://central.test/api/v1/reseller-panel/', '', $request->url());
            if ($this->trouble !== null) {
                return $this->trouble === 0 ? Http::failedConnection() : Http::response(['message' => 'x'], $this->trouble);
            }
            if ($path === 'branding') {
                return Http::response(['data' => $this->brand]);
            }
            $file = $this->files[basename($path)] ?? 404;

            return is_int($file) ? Http::response('', $file) : Http::response($file);
        });
    }

    private static function png(int $size): string
    {
        $image = imagecreatetruecolor($size, $size);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function copy()
    {
        return $this->postJson('/api/admin/site-setting/copy-brand');
    }

    public function test_the_whole_brand_is_copied(): void
    {
        $this->copy()->assertOk()->assertExactJson(['message' => 'Your Whitelabel is copied.', 'missing' => []]);

        $settings = SiteSetting::sole();
        $this->assertSame(['RaviCloud', 'Fast servers', '1a2b3c', 'OWN', 12], [$settings->app_name, $settings->tag_line, $settings->color_code, $settings->header, (int) $settings->sa_org_id]);
        $this->assertEquals((new ColorPalette)->forColor('1a2b3c'), $settings->color_palette);
        foreach (['logo' => 'png', 'logo_dark' => 'svg', 'icon' => 'png', 'favicon' => 'png'] as $image => $ending) {
            $this->assertStringEndsWith(".{$ending}", $settings->{$image});
            $this->assertSame($this->files[$image], Storage::disk('public')->get("{$image}/{$settings->{$image}}"));
        }
        $this->assertNull($settings->icon_dark);
        $this->assertSame('Whitelabel copied from ServerAvatar. Changed: name from Hosting to RaviCloud, tag line from Server hosting to Fast servers, colour from 159C8C to 1a2b3c, logo, dark logo, icon, favicon.', AdminActivity::latest('id')->value('content'));

        $shown = $this->getJson('/api/site-setting')->assertOk()->json();
        $shown = $shown['siteSetting'] ?? $shown['site_setting'] ?? $shown;
        $this->assertSame([url("/storage/logo_dark/{$settings->logo_dark}"), null], [$shown['logo_dark'], $shown['icon_dark']]);
    }

    public function test_a_second_copy_replaces_the_files_and_keeps_what_central_does_not_have(): void
    {
        $this->copy();
        $old = SiteSetting::sole();
        // Now without a dark logo and without an icon there.
        $this->brand = ['images' => ['logo', 'favicon']] + $this->brand;
        $this->files['logo'] = self::png(5);
        $this->copy()->assertOk();
        $new = SiteSetting::sole();

        $this->assertNull($new->logo_dark, 'it belonged to the old logo');
        $this->assertSame($old->icon, $new->icon);
        Storage::disk('public')->assertMissing(["logo/{$old->logo}", "logo_dark/{$old->logo_dark}", "favicon/{$old->favicon}"]);
        Storage::disk('public')->assertExists(["logo/{$new->logo}", "icon/{$new->icon}", "favicon/{$new->favicon}"]);
    }

    public function test_a_picture_that_cannot_be_had_keeps_the_old_one(): void
    {
        $this->copy();
        $old = SiteSetting::sole();
        $this->files = ['logo' => 500, 'logo_dark' => '<html><script>alert(1)</script></html>', 'icon' => self::png(4), 'favicon' => ''] + $this->files;
        $this->copy()->assertOk()->assertJsonPath('missing', ['logo', 'logo_dark', 'favicon']);

        $new = SiteSetting::sole();
        $this->assertSame([$old->logo, $old->logo_dark, $old->favicon], [$new->logo, $new->logo_dark, $new->favicon]);
        Storage::disk('public')->assertExists("logo/{$old->logo}");
    }

    public function test_nothing_changes_without_a_whitelabel_or_without_central(): void
    {
        $before = SiteSetting::sole()->getAttributes();
        $this->brand = null;
        $this->copy()->assertStatus(409)->assertJsonPath('message', 'There is no Whitelabel in your ServerAvatar account yet. Please fill it in there first.');
        // 404: a Central that does not have this yet.
        foreach ([0, 500, 401, 404] as $this->trouble) {
            $this->copy()->assertStatus(503);
        }
        $this->assertSame($before, SiteSetting::sole()->getAttributes());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, AdminActivity::count());
    }

    public function test_only_an_administrator_copies(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));
        $this->copy()->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->copy()->assertUnauthorized();
        Http::assertNothingSent();
    }

    /** @return array<string, array{string, string|null}> */
    public static function files(): array
    {
        return [
            'png' => [self::png(1), 'png'],
            'svg' => [self::SVG, 'svg'],
            'svg with its first line' => ['<?xml version="1.0" encoding="UTF-8"?>'."\n".self::SVG, 'svg'],
            'a page' => ['<!DOCTYPE html><html><body>x</body></html>', null],
            'php' => ['<?php echo 1;', null],
            'text' => ['hello', null],
            'nothing' => ['', null],
            'too big' => [str_pad(self::png(1), 2 * 1024 * 1024 + 1, 'x'), null],
            'svg with a script' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', null],
            'svg with an event' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', null],
            'svg with a page in it' => ['<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><b/></foreignObject></svg>', null],
            'svg with a script address' => ['<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"/></svg>', null],
            'svg with an entity' => ['<svg xmlns="http://www.w3.org/2000/svg"><!ENTITY x "y"></svg>', null],
        ];
    }

    #[DataProvider('files')]
    public function test_only_pictures_are_stored(string $bytes, ?string $ending): void
    {
        $name = BrandFile::store('logo', $bytes);
        $ending === null ? $this->assertNull($name) : $this->assertStringEndsWith(".{$ending}", (string) $name);
        $this->assertCount($ending === null ? 0 : 1, Storage::disk('public')->allFiles());
    }

    public function test_the_dark_pictures_can_be_uploaded_and_removed_here(): void
    {
        $form = ['sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'Server hosting', 'color_code' => '159C8C', 'header' => 'OWN'];
        $save = fn (array $more) => $this->patch('/api/admin/site-setting', $more + $form, ['Accept' => 'application/json']);
        $save(['logo_dark' => UploadedFile::fake()->image('a.png'), 'icon_dark' => UploadedFile::fake()->image('b.png')])->assertOk();
        $first = SiteSetting::sole();
        Storage::disk('public')->assertExists(["logo_dark/{$first->logo_dark}", "icon_dark/{$first->icon_dark}"]);
        $this->assertSame('Site settings changed: dark logo, dark icon.', AdminActivity::latest('id')->value('content'));

        $save([])->assertOk();
        $this->assertSame($first->logo_dark, SiteSetting::sole()->logo_dark, 'saving without a file keeps it');

        $save(['remove_logo_dark' => '1'])->assertOk();
        $this->assertSame([null, $first->icon_dark], [SiteSetting::sole()->logo_dark, SiteSetting::sole()->icon_dark]);
        Storage::disk('public')->assertMissing("logo_dark/{$first->logo_dark}");
        $save(['logo_dark' => UploadedFile::fake()->create('a.svg', 1, 'image/svg+xml')])->assertStatus(422);
    }

    public function test_the_emails_show_no_svg(): void
    {
        $settings = SiteSetting::sole();
        $header = function (?string $icon, ?string $logo) use ($settings): string {
            $settings->update(['icon' => $icon, 'logo' => $logo]);
            (new AppServiceProvider($this->app))->boot();

            return (new SendTestMail(User::first()))->render();
        };
        $this->assertStringContainsString('/storage/icon/a.png"', $header('a.png', 'b.png'));
        $this->assertStringContainsString('/storage/logo/b.png"', $header('a.svg', 'b.png'));
        $this->assertStringNotContainsString('<img', $header('a.svg', 'b.svg'));
    }

    public function test_a_user_keeps_the_theme(): void
    {
        $ann = User::factory()->create(['role' => 'customer']);
        Sanctum::actingAs($ann->fresh());
        $this->assertSame('system', $this->getJson('/api/user/me')->json('user.theme') ?? $ann->fresh()->theme);
        $this->patchJson('/api/user/theme', ['theme' => 'dark'])->assertOk();
        $this->assertSame('dark', $ann->fresh()->theme);
        $this->patchJson('/api/user/theme', ['theme' => 'pink'])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->patchJson('/api/user/theme', ['theme' => 'light'])->assertUnauthorized();
    }
}
