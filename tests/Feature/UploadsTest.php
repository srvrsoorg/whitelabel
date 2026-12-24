<?php

namespace Tests\Feature;

use App\Models\Admin\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Uploads are public files on the panel's own domain: they may only ever be opened as pictures. */
class UploadsTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        User::factory()->create(['role' => 'administrator']);
    }

    /** A real file: the fake ones of Laravel take their type from the name. */
    private function file(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function picture(string $name, string $more = ''): UploadedFile
    {
        return $this->file($name, base64_decode(self::PNG).$more);
    }

    #[DataProvider('names')]
    public function test_an_attachment_is_named_by_what_it_is(string $name): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $script = '<script>alert(1)</script>';

        $this->post('/api/user/tickets', ['title' => 'Help', 'department' => 'x', 'description' => 'x', 'attachment' => $this->picture($name, $script)], ['Accept' => 'application/json'])->assertOk();
        $ticket = $user->tickets()->sole();
        $this->post("/api/user/tickets/{$ticket->id}/reply", ['attachment' => $this->picture($name, $script)], ['Accept' => 'application/json'])->assertOk();

        $files = Storage::disk('public')->files('ticket');
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            $this->assertStringEndsWith('.png', $file);
        }
        $this->assertStringEndsWith('.png', $this->getJson("/api/user/tickets/{$ticket->id}/replies")->assertOk()->json('replies.replies.1.attachment'));
    }

    public static function names(): array
    {
        return [['photo.png'], ['photo.html'], ['photo.svg'], ['photo.xhtml'], ['photo']];
    }

    public function test_a_page_is_no_picture(): void
    {
        Sanctum::actingAs(User::factory()->create());
        foreach (['page.html', 'page.png', 'page.svg'] as $name) {
            $this->post('/api/user/tickets', ['title' => 'Help', 'department' => 'x', 'description' => 'x', 'attachment' => $this->file($name, '<html><script>alert(1)</script></html>')], ['Accept' => 'application/json'])->assertUnprocessable();
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_the_brand_pictures_still_work(): void
    {
        Sanctum::actingAs(User::where('role', 'administrator')->sole());
        $this->post('/api/admin/site-setting', ['_method' => 'PATCH', 'sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'x', 'color_code' => '159C8C', 'logo' => $this->picture('logo.html'), 'icon' => $this->picture('icon.png'), 'favicon' => $this->picture('favicon.svg')], ['Accept' => 'application/json'])->assertOk();

        $brand = SiteSetting::sole();
        $this->assertStringEndsWith('.png', $brand->logo);
        $this->assertStringEndsWith('.png', $brand->icon);
        $this->assertStringEndsWith('.png', $brand->favicon);
        Storage::disk('public')->assertExists(["logo/{$brand->logo}", "favicon/{$brand->favicon}"]);
    }

    /** The reseller's cloud keys go over these connections. */
    public function test_no_connection_skips_the_certificate_check(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $this->assertDoesNotMatchRegularExpression('/[\'"]verify[\'"]\s*=>\s*false|withoutVerifying/', file_get_contents($file), $file);
        }
    }
}
