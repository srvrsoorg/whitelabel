<?php

namespace App\Services\Setup;

use App\Enums\UserStatus;
use App\Http\Helper;
use App\Models\Admin\BasicDetail;
use App\Models\Admin\SiteSetting;
use App\Models\User;
use App\Services\Branding\CentralBrand;
use App\Services\Branding\ColorPalette;
use Database\Seeders\CountryTableSeeder;
use Database\Seeders\WebhookEventSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The first setup of a new panel: tables, lists, licence and administrator. May run again after a
 * failure. The site settings are saved last: once they exist the panel counts as set up, and
 * another run changes nothing.
 */
class PanelSetup
{
    /** Set when database/world.sql was read to its end; a run that stopped half-way starts it again. */
    private const WORLD_IMPORTED = 'world_imported';

    private const COLOR = '159C8C';

    public function __construct(private readonly CentralLicense $license, private readonly CentralBrand $brand) {}

    /**
     * @param  array{email: string, password: string, license_key: string, organization_id: int}  $input
     * @param  callable(string): void  $say
     *
     * @throws SetupFailed
     */
    public function run(#[\SensitiveParameter] array $input, callable $say): void
    {
        $say('Creating the tables.');
        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new SetupFailed('The tables could not be created.');
        }

        if (SiteSetting::query()->exists()) {
            $say('This panel is already set up. Nothing was changed.');

            return;
        }

        $this->importWorld($say);
        (new WebhookEventSeeder)->run();

        $say('Checking the licence.');
        if (! $this->license->verify($input['license_key'], (string) parse_url((string) config('app.url'), PHP_URL_HOST))) {
            $say('ServerAvatar could not be reached, so the licence is checked when the panel first uses it.');
        }

        DB::transaction(function () use ($input): void {
            BasicDetail::updateOrCreate(['key' => 'license_key'], ['value' => $input['license_key']]);
            $this->administrator($input['email'], $input['password']);
            SiteSetting::create([
                'sa_org_id' => $input['organization_id'],
                'app_name' => 'Hosting',
                'tag_line' => 'Server hosting',
                'color_code' => self::COLOR,
                'color_palette' => (new ColorPalette)->forColor(self::COLOR),
            ]);
        });

        Artisan::call('storage:link', ['--force' => true]);
        $this->copyBrand($say);
        $say('The panel is ready.');
    }

    /** The panel works without it: an administrator can copy it later in the site settings. */
    private function copyBrand(callable $say): void
    {
        $say('Copying the brand.');
        try {
            $missing = $this->brand->copyTo(SiteSetting::query()->firstOrFail());
            $say(match (true) {
                $missing === null => 'There is no Whitelabel, so the panel starts with the default brand.',
                $missing === [] => 'The brand is copied.',
                default => 'The brand is copied, without: '.implode(', ', $missing).'.',
            });
        } catch (Throwable $e) {
            report($e);
            $say('The brand could not be copied. It can be done later in the site settings.');
        }
    }

    /** One administrator: a second run takes the one an unfinished setup left. */
    private function administrator(string $email, #[\SensitiveParameter] string $password): void
    {
        $user = User::withTrashed()->firstWhere('role', 'administrator') ?? new User(['timezone' => 'UTC']);
        $user->forceFill([
            'name' => 'Administrator',
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'administrator',
            'avatar' => Helper::gravatar($email),
            'status' => UserStatus::ACTIVE(),
            'email_verified_at' => now(),
            'deleted_at' => null,
        ])->save();
    }

    /** Countries, states and cities. The file drops and makes its own tables, so it is read once. */
    private function importWorld(callable $say): void
    {
        if (BasicDetail::query()->where('key', self::WORLD_IMPORTED)->exists()) {
            return;
        }

        $say('Importing the countries.');
        app(CountryTableSeeder::class)->import();

        foreach (['countries', 'states', 'cities'] as $table) {
            if (! Schema::hasTable($table) || ! DB::table($table)->exists()) {
                throw new SetupFailed("The list of {$table} could not be imported.");
            }
        }
        BasicDetail::create(['key' => self::WORLD_IMPORTED, 'value' => true]);
    }
}
