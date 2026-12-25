<?php

namespace Tests\Feature;

use App\Models\Admin\BasicDetail;
use App\Models\Admin\SiteSetting;
use App\Models\User;
use Database\Seeders\CountryTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Output\BufferedOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** `panel:setup`: what a new panel needs, once, and again after a failure. */
class PanelSetupTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'LicenceKey0123456789';

    private int $imports = 0;

    /** @var array<int, string> */
    private array $lists = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://panel.example.com', 'app.serveravatar' => 'https://central.test']);
        Http::preventStrayRequests();
        $this->world(['countries', 'states', 'cities']);
        // The lists are temporary tables here, which hasTable() doesn't see.
        Schema::partialMock()->shouldReceive('hasTable')->andReturnUsing(fn (string $table): bool => in_array($table, $this->lists, true) || ! in_array($table, ['countries', 'states', 'cities'], true));
    }

    /** The import without its 20 MB file: makes these tables with one row. */
    private function world(array $tables): void
    {
        $count = function (): void {
            $this->imports++;
        };
        $this->app->instance(CountryTableSeeder::class, new class($tables, $count) extends CountryTableSeeder
        {
            public function __construct(private array $tables, private \Closure $count) {}

            public function import(): void
            {
                ($this->count)();
                foreach ($this->tables as $table) {
                    DB::statement("create temporary table if not exists {$table} (id int)");
                    DB::table($table)->insert(['id' => 1]);
                }
            }
        });
        $this->lists = $tables;
    }

    private function central(int $status = 200, array $body = ['data' => ['active' => true]]): void
    {
        Http::fake(['central.test/*' => Http::response($body, $status)]);
    }

    /** @return array{0: int, 1: string} exit code and output */
    private function setUpPanel(array $overrides = [], ?string $raw = null): array
    {
        $this->app->instance('panel.setup.input', $raw ?? json_encode($overrides + [
            'email' => 'owner@example.com', 'password' => 'S3cret!pass', 'license_key' => self::KEY, 'organization_id' => 12,
        ]));

        // Its own buffer: the commands it runs would replace Artisan::output().
        $output = new BufferedOutput;

        return [Artisan::call('panel:setup', [], $output), $output->fetch()];
    }

    public function test_it_makes_the_administrator_the_licence_and_the_settings(): void
    {
        $this->central();
        [$exit, $output] = $this->setUpPanel();

        $this->assertSame(0, $exit, $output);
        $admin = User::query()->sole();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertSame('owner@example.com', $admin->email);
        $this->assertTrue(Hash::check('S3cret!pass', $admin->password));
        $this->assertNotNull($admin->email_verified_at);
        $this->assertSame(self::KEY, BasicDetail::query()->where('key', 'license_key')->sole()->value);
        $this->assertSame(12, (int) SiteSetting::query()->sole()->sa_org_id);
        $this->assertSame(12, DB::table('webhook_events')->count());
        $this->assertStringNotContainsString(self::KEY, $output);
        $this->assertStringNotContainsString('S3cret!pass', $output);
        Http::assertSent(fn ($request) => $request->url() === 'https://central.test/api/v1/reseller-panel/license?domain=panel.example.com'
            && $request->hasHeader('Authorization', 'Bearer '.self::KEY));
    }

    public function test_a_new_panel_starts_with_the_resellers_whitelabel(): void
    {
        Storage::fake('public');
        $file = UploadedFile::fake()->image('x.png', 2, 2);
        $png = (string) file_get_contents($file->getPathname());
        Http::fake([
            'central.test/api/v1/reseller-panel/license*' => Http::response(['data' => ['active' => true]]),
            'central.test/api/v1/reseller-panel/branding' => Http::response(['data' => ['name' => 'RaviCloud', 'tag_line' => 'Fast', 'color' => '1a2b3c', 'images' => ['logo']]]),
            'central.test/api/v1/reseller-panel/branding/images/logo' => Http::response($png),
        ]);
        [$exit, $output] = $this->setUpPanel();

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('The brand is copied.', $output);
        $settings = SiteSetting::query()->sole();
        $this->assertSame(['RaviCloud', '1a2b3c', 12], [$settings->app_name, $settings->color_code, (int) $settings->sa_org_id]);
        Storage::disk('public')->assertExists("logo/{$settings->logo}");
    }

    public function test_the_setup_goes_on_without_the_brand(): void
    {
        foreach (['no Whitelabel' => Http::response(['data' => null]), 'an older Central' => Http::response(['message' => 'Not found.'], 404), 'no answer' => Http::response('', 502)] as $case => $answer) {
            SiteSetting::query()->forceDelete();
            User::query()->forceDelete();
            Http::swap(new Factory);
            Http::fake(['central.test/*/license*' => Http::response(['data' => ['active' => true]]), 'central.test/*/branding' => $answer]);
            [$exit, $output] = $this->setUpPanel();

            $this->assertSame(0, $exit, $case);
            $this->assertStringContainsString('The panel is ready.', $output);
            $this->assertSame('Hosting', SiteSetting::query()->sole()->app_name, $case);
        }
    }

    public function test_the_administrator_can_log_in(): void
    {
        $this->central();
        $this->setUpPanel();

        $this->postJson('/api/login', ['email' => 'owner@example.com', 'password' => 'S3cret!pass'])->assertOk()->assertJsonPath('user.is_admin', true);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->central();
        $this->setUpPanel();
        [$exit] = $this->setUpPanel(['email' => 'other@example.com', 'password' => 'An0ther!pass', 'license_key' => 'other']);

        $this->assertSame(0, $exit);
        $this->assertSame('owner@example.com', User::query()->sole()->email);
        $this->assertSame(self::KEY, BasicDetail::query()->where('key', 'license_key')->sole()->value);
        $this->assertSame(1, $this->imports);
    }

    public function test_central_refusing_the_licence_stops_it_and_a_retry_works(): void
    {
        Http::fakeSequence('central.test/*')->push(['message' => 'This licence key is not valid.'], 401)->push(['data' => []]);
        [$exit, $output] = $this->setUpPanel();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('This licence key is not valid.', $output);
        $this->assertSame(0, User::query()->count());
        $this->assertFalse(SiteSetting::query()->exists());

        $this->assertSame(0, $this->setUpPanel()[0]);
        $this->assertSame(1, User::query()->count());
        $this->assertSame(1, $this->imports, 'the countries are read once');
    }

    public function test_it_goes_on_when_central_does_not_answer(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->assertSame(0, $this->setUpPanel()[0]);
        $this->assertTrue(SiteSetting::query()->exists());
    }

    public function test_an_administrator_of_an_unfinished_setup_is_taken_over(): void
    {
        $this->central();
        $left = User::factory()->create(['role' => 'administrator', 'email' => 'old@example.com']);
        $left->delete();

        $this->assertSame(0, $this->setUpPanel()[0]);
        $this->assertSame([$left->id, 'owner@example.com'], [User::query()->sole()->id, User::query()->sole()->email]);
    }

    public function test_a_missing_list_stops_it(): void
    {
        $this->central();
        $this->world(['countries', 'states']);
        [$exit, $output] = $this->setUpPanel();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('cities', $output);
        $this->assertFalse(SiteSetting::query()->exists());
    }

    public function test_an_empty_list_stops_it(): void
    {
        $this->central();
        $this->app->instance(CountryTableSeeder::class, new class extends CountryTableSeeder
        {
            public function import(): void
            {
                foreach (['countries', 'states', 'cities'] as $table) {
                    DB::statement("create temporary table if not exists {$table} (id int)");
                    DB::table($table)->delete();
                }
            }
        });

        $this->assertSame(1, $this->setUpPanel()[0]);
        $this->assertFalse(SiteSetting::query()->exists());
    }

    #[DataProvider('badInput')]
    public function test_it_refuses_wrong_values(array $overrides, ?string $raw = null): void
    {
        $this->assertSame(2, $this->setUpPanel($overrides, $raw)[0]);
        $this->assertSame(0, User::query()->count());
    }

    public static function badInput(): array
    {
        return [
            'no JSON' => [[], 'nonsense'], 'nothing' => [[], ''],
            'email' => [['email' => 'owner']], 'short password' => [['password' => 'short']],
            'a password the login form refuses' => [['password' => str_repeat('a', 33)]],
            'licence' => [['license_key' => '']], 'organization' => [['organization_id' => 0]],
        ];
    }

    public function test_a_slow_job_is_not_given_out_twice(): void
    {
        $this->assertGreaterThan(config('horizon.defaults.supervisor-1.timeout'), config('queue.connections.redis.retry_after'));
    }

    public function test_the_version_file_holds_one_version(): void
    {
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+\n$/', file_get_contents(base_path('VERSION')));
    }
}
