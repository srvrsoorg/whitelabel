<?php

namespace Tests\Feature;

use App\Mail\User\EmailVerification;
use App\Mail\User\PasswordResetLink;
use App\Models\Admin\BasicDetail;
use App\Models\Admin\Smtp;
use App\Models\Admin\Webhook\Webhook;
use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;
use App\Models\User;
use App\Services\ActivityLog;
use App\Services\LogLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** The answers in the user's language; the emails, the database and the logs stay English. */
class LanguageTest extends TestCase
{
    use RefreshDatabase;

    /** Not for a page: the queue, the logs, the emails to an administrator, other programs. */
    private const NOT_SHOWN = '#^(Console|Mail|Models|Observers|Services/(Setup|WebhookService|Cloud/Cloud|Server/CloudMachines)|Jobs/(Subscription|User)|Http/Controllers/Webhook)#';

    /** Sentences that are kept with a failed upgrade, for the email to the administrator; saved texts; parts of one. */
    private const NOT_AN_ANSWER = [
        'The server was deleted.', 'The machine did not shut down.', 'The answer was not understood.', 'It took too long. The cloud company may still be working on it.',
        'The cloud company did not start the change.', 'The machine has its new size, but it did not start again.', 'Add wallet credits.',
    ];

    /** @return array<string, array{string}> */
    public static function translated(): array
    {
        return ['de' => ['de'], 'es' => ['es'], 'fr' => ['fr'], 'hi' => ['hi'], 'ja' => ['ja'], 'pt' => ['pt'], 'ru' => ['ru']];
    }

    /** @return array<string, string> */
    private static function sentences(string $language): array
    {
        return json_decode((string) file_get_contents(lang_path("{$language}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    // ---- Nothing is missing ------------------------------------------------

    /** Every text in the code that ends like a sentence, and everything in __(). */
    public function test_every_answer_has_its_translation(): void
    {
        $found = [];
        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (preg_match(self::NOT_SHOWN, $file->getRelativePathname())) {
                continue;
            }
            $code = '';
            $tokens = array_values(array_filter(token_get_all($file->getContents()), fn ($token) => ! is_array($token) || ! in_array($token[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)));
            foreach ($tokens as $i => $token) {
                if (! is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                    continue;
                }
                // Lines for the logs are another matter.
                $before = implode('', array_map(fn ($t) => is_array($t) ? $t[1] : $t, array_slice($tokens, max(0, $i - 12), min(12, $i))));
                if (preg_match('/(\bLog::\w+|RuntimeException)\([^;]*$/', $before)) {
                    continue;
                }
                $text = eval("return {$token[1]};");
                if (preg_match('/^(:\w+ |[A-Z]).*\s.*[.!]$/s', $text) || str_ends_with($before, '__(') || str_ends_with($before, '$fail(') || (preg_match('/LogLine::of\([^,]*$/', $before) && ! in_array($tokens[$i + 1], ['?', ']'], true))) {
                    $found[$text] = $file->getRelativePathname();
                }
            }
        }
        $found = Arr::except($found, self::NOT_AN_ANSWER);
        $this->assertGreaterThan(200, count($found));
        $this->assertSame([], array_diff_key($found, self::sentences('de')), 'add these to every file in lang/');
    }

    #[DataProvider('translated')]
    public function test_a_language_is_complete(string $language): void
    {
        $this->assertContains($language, config('app.languages'));
        $sentences = self::sentences($language);
        $this->assertSame([], array_merge(array_diff_key(self::sentences('de'), $sentences), array_diff_key($sentences, self::sentences('de'))));
        foreach ($sentences as $english => $translated) {
            $this->assertNotSame('', trim($translated), $english);
            $this->assertSame(self::blanks($english), self::blanks($translated), $english);
        }
        // A word may be the same in two languages, a language is not.
        $this->assertLessThan(16, count(array_filter($sentences, fn ($translated, $english) => $translated === $english, ARRAY_FILTER_USE_BOTH)));

        $rules = require lang_path("{$language}/validation.php");
        $english = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        unset($english['custom'], $english['attributes']);
        foreach (Arr::dot($english) as $rule => $text) {
            $this->assertSame(self::blanks($text), self::blanks((string) Arr::get($rules, $rule)), $rule);
        }
        $this->assertSame(array_keys((require lang_path('de/validation.php'))['attributes']), array_keys($rules['attributes']));
    }

    /** @return list<string> the places for a name or a number */
    private static function blanks(string $text): array
    {
        preg_match_all('/:[a-z]\w*/i', $text, $blanks);
        $blanks = array_unique($blanks[0]);
        sort($blanks);

        return $blanks;
    }

    /** The names of the fields that a person fills in. */
    public function test_every_field_has_its_name(): void
    {
        $fields = [];
        foreach (Finder::create()->files()->in(app_path('Http/Controllers'))->name('*.php') as $file) {
            preg_match_all('/[\'"]([a-z]\w*)[\'"]\s*=>\s*(?:\[\s*)?[\'"](?:required|nullable|sometimes)/i', $file->getContents(), $names);
            $fields = array_merge($fields, $names[1]);
        }
        // Sent by the page itself.
        $own = ['login_token', 'token', 'session_id', 'credits_shown', 'promo_code_id', 'promo_code_type', 'payment_link', 'tax_details', 'currency_locale', 'currency_symbol', 'email_verified_at', 'is_admin', 'remove_icon_dark', 'remove_logo_dark', 'paid_at_human', 'refunded_at_human'];
        $this->assertSame([], array_values(array_diff(array_unique($fields), $own, array_keys((require lang_path('de/validation.php'))['attributes']))));
    }

    // ---- Which language ----------------------------------------------------

    public function test_english_until_somebody_chooses(): void
    {
        // What a browser sends by itself changes nothing: the page would stay English.
        $answer = $this->withHeader('Accept-Language', 'de-DE,de;q=0.9')->postJson('/api/login', ['email' => 'x@example.com', 'password' => 'x']);
        $this->assertSame('The selected email is not registered.', $answer->json('errors.email.0'));
        foreach (['xx', 'de-DE', '../de', ''] as $unknown) {
            $this->withHeader('X-Language', $unknown)->getJson('/api/me')->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
        }
    }

    public function test_the_page_asks_before_it_knows_who_it_is(): void
    {
        $this->withHeader('X-Language', 'de')->getJson('/api/me')->assertUnauthorized()->assertJsonPath('message', self::sentences('de')['Unauthenticated.']);
        $this->withHeader('X-Language', 'hi')->postJson('/api/login', ['email' => 'x@example.com', 'password' => 'x'])
            ->assertStatus(422)->assertJsonPath('errors.email.0', self::sentences('hi')['The selected email is not registered.']);
    }

    public function test_a_user_keeps_the_language_and_the_page_can_ask_for_another(): void
    {
        $ann = User::factory()->create();
        Sanctum::actingAs($ann);
        $this->patchJson('/api/user/theme', ['theme' => 'dark'])->assertJsonPath('message', 'The theme is saved.');
        $this->patchJson('/api/user/language', ['language' => 'fr'])->assertOk()->assertJsonPath('message', self::sentences('fr')['The language is saved.']);
        Sanctum::actingAs($ann->fresh());
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.language', 'fr');
        Sanctum::actingAs($ann->fresh());
        $this->patchJson('/api/user/theme', ['theme' => 'dark'])->assertJsonPath('message', self::sentences('fr')['The theme is saved.']);
        $this->withHeader('X-Language', 'en')->patchJson('/api/user/theme', ['theme' => 'dark'])->assertJsonPath('message', 'The theme is saved.');
        $this->flushHeaders()->patchJson('/api/user/language', ['language' => 'xx'])->assertStatus(422);
        $this->assertSame('fr', $ann->fresh()->language);
    }

    public function test_a_new_account_starts_in_the_language_of_the_page(): void
    {
        Mail::fake();
        Smtp::forceCreate(['host' => 'x', 'port' => 25, 'username' => 'x', 'password' => 'x', 'from_name' => 'x', 'from_email' => 'x@example.com', 'encryption' => 'tls']);
        $form = ['name' => 'Ann Lee', 'email' => 'ann@example.com', 'country_name' => 'India', 'country_code' => 'IN', 'region_name' => 'Gujarat', 'region_code' => 'GJ', 'password' => 'Secret-123'];
        $this->withHeader('X-Language', 'ja')->postJson('/api/register', $form)->assertOk();
        $this->assertSame('ja', User::sole()->language);
        // The emails do not follow it.
        Mail::assertQueued(EmailVerification::class, fn ($mail) => $mail->locale === null && $mail->hasSubject('Confirm your email address for '.config('app.title')));
        $this->postJson('/api/forgot-password', ['email' => 'ann@example.com'])->assertOk()->assertJsonPath('message', self::sentences('ja')['You will get an email with a link in a moment.']);
        // Written while the request is still running.
        Mail::assertSent(PasswordResetLink::class, fn ($mail) => str_contains($mail->render(), 'Hello Ann Lee,'));
    }

    // ---- What is translated ------------------------------------------------

    public function test_the_errors_of_a_form(): void
    {
        Sanctum::actingAs(User::factory()->create(['language' => 'de']));
        $errors = $this->patchJson('/api/billing-details', ['name' => 'Win at evil.com', 'postal_code' => '!'])->assertStatus(422)->json();
        $all = Arr::flatten($errors['errors']);
        $names = (require lang_path('de/validation.php'))['attributes'];
        $this->assertSame(str_replace(':attribute', $names['name'], self::sentences('de')['The :attribute can not be a web address. Please add a space after the dot.']), $errors['errors']['name'][0]);
        $this->assertStringContainsString($names['email'], $errors['errors']['email'][0]);
        foreach ($all as $error) {
            $this->assertDoesNotMatchRegularExpression('/\b(The|field|is required)\b|:attribute/', $error);
        }
        $this->assertSame($all[0].' '.str_replace(':count', (string) (count($all) - 1), self::sentences('de')['(and :count more errors)']), $errors['message']);

        // One of our own sentences first: it is translated after Laravel has put the message together.
        $own = $this->postJson('/api/user/delete', ['password' => 'Wrong-123'])->assertStatus(422)->json();
        $this->assertSame([self::sentences('de')['The password you entered is incorrect.']], $own['errors']['password']);
        $this->assertSame($own['errors']['password'][0], $own['message']);
        $two = $this->patchJson('/api/user/change-password', ['current_password' => 'Wrong-123'])->assertStatus(422)->json();
        $this->assertSame(self::sentences('de')['The current password you entered is incorrect.'].' '.str_replace(':count', '1', self::sentences('de')['(and :count more error)']), $two['message']);
    }

    public function test_a_name_and_a_number_inside_a_sentence(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator', 'language' => 'es']));
        $hook = Webhook::create(['name' => 'The theme is saved.', 'url' => 'https://example.com', 'status' => 1]);
        $off = $this->patchJson("/api/admin/webhooks/{$hook->id}/toggle");
        // What a person wrote stays as it is, even when it looks like one of our sentences.
        $this->assertSame(str_replace(':name', 'The theme is saved.', self::sentences('es')['The webhook :name is disabled.']), $off->assertOk()->json('message'));

        foreach (range(1, 6) as $try) {
            $last = $this->withHeader('X-Language', 'ru')->postJson('/api/login', ['email' => User::first()->email, 'password' => 'Wrong-123']);
        }
        $last->assertStatus(429);
        $this->assertMatchesRegularExpression('/^'.str_replace('\:count', '\d+', preg_quote(self::sentences('ru')['Too many wrong attempts! Please try again in :count seconds.'], '/')).'$/u', $last->json('message'));
    }

    /** They are saved in English while the server is made, and read in any language later. */
    public function test_what_was_saved_in_english(): void
    {
        config(['app.serveravatar' => 'https://central.test']);
        BasicDetail::create(['key' => 'license_key', 'value' => 'KEY']);
        $title = 'Setting up HTTPS';
        Http::fake(function () use (&$title) {
            return Http::response(['data' => ['status' => 'installing', 'installation' => ['step' => 6, 'total' => 8, 'title' => $title]]]);
        });
        $ann = User::factory()->create(['language' => 'hi']);
        Sanctum::actingAs($ann);
        $server = Server::factory()->create(['user_id' => $ann->id, 'agent_status' => 'installing', 'sa_server_id' => 3000, 'sa_id_updated' => true]);
        $label = fn () => $this->patchJson("/api/servers/{$server->id}/update")->assertOk()->json('response.label');
        $this->assertSame(self::sentences('hi')['Setting up HTTPS'], $label());
        $title = 'A step nobody knows';
        $this->assertSame('A step nobody knows', $label(), 'an unknown text stays');

        $server->update(['agent_status' => 'failed']);
        $server->metas()->create(['name' => 'error_message', 'value' => 'The installation stopped with an error on the server.']);
        $this->assertSame(self::sentences('hi')['The installation stopped with an error on the server.'], $label());
        $this->assertSame('The installation stopped with an error on the server.', $server->metas()->where('name', 'error_message')->value('value'));

        $server->update(['agent_status' => '1']);
        ServerUpgrade::create(['server_id' => $server->id, 'to_plan_id' => 1, 'old_price' => 1, 'new_price' => 2, 'status' => ServerUpgrade::FINISHED, 'finished_at' => now()]);
        $this->assertSame(self::sentences('hi')['The upgrade is finished.'], $this->getJson("/api/servers/{$server->id}")->assertOk()->json('page.upgrade.message'));
    }

    public function test_an_answer_that_is_an_array(): void
    {
        $ann = User::factory()->create();
        $ticket = $ann->tickets()->create(['title' => 'x', 'department' => 'x', 'status' => 'closed']);
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $this->withHeader('X-Language', 'pt')->patchJson("/api/admin/tickets/{$ticket->id}/open")->assertOk()->assertJsonPath('message', self::sentences('pt')['The ticket is open again.']);
    }

    /** Saved in English and in parts, read by everybody in their own language. */
    public function test_the_activity_log(): void
    {
        config(['currency.default' => 'USD', 'currency.locale' => 'en-US']);
        $admin = User::factory()->create(['name' => 'Ravi', 'role' => 'administrator']);
        $ann = User::factory()->create(['name' => 'Ann (:changes)', 'language' => 'de']);
        $changes = ActivityLog::changes(['credits' => 10, 'status' => 'active', 'region' => 'credits', 'x' => ''], ['credits' => 50, 'status' => 'banned', 'region' => '', 'x' => 'paid'], ['credits' => 'credits|money', 'status' => 'status|word', 'region' => 'region|text', 'x' => 'password']);
        $line = LogLine::of('Account changed: :changes.', ['changes' => $changes]);
        ActivityLog::byAdministrator($ann, 'Account', 'Update', $line);
        ActivityLog::administrator('User', 'Update', LogLine::of(':who changed: :changes.', ['who' => ActivityLog::who($ann, true), 'changes' => $changes]), $admin);
        $ann->activities()->create(['on' => 'Server', 'action' => 'Old', 'content' => 'A line of version 7.', 'ip' => null]);

        $english = 'Account changed: credits from $10.00 to $50.00, status from active to banned, region from credits to nothing, password (by an administrator).';
        $this->assertSame($english, DB::table('activities')->where('action', 'Update')->value('content'));
        foreach (array_keys(self::translated()) as $language) {
            $say = self::sentences($language);
            $from = fn (string $what, string $old, string $new) => strtr($say[':what from :old to :new'], [':what' => $say[$what], ':old' => $old, ':new' => $new]);
            $list = implode($language === 'ja' ? '、' : ', ', [$from('credits', '$10.00', '$50.00'), $from('status', $say['active'], $say['banned']), $from('region', 'credits', $say['nothing']), $say['password']]);
            $changed = preg_replace('/[.。।]$/u', '', strtr($say['Account changed: :changes.'], [':changes' => $list]));

            Sanctum::actingAs($ann->fresh());
            $log = $this->withHeader('X-Language', $language)->getJson('/api/activities?per_page=10&type=Account')->assertOk();
            $this->assertSame(strtr($say[':line (by an administrator).'], [':line' => $changed]), $log->json('activities.data.0.content'));
            $this->assertSame(['Account', 'Update'], [$log->json('activities.data.0.on'), $log->json('activities.data.0.action')], 'the filter needs them as they are');
            $this->assertSame([$say['Server'], 'Old'], [$log->json('names.Server'), $log->json('names.Old')]);
            $this->assertArrayNotHasKey('parts', $log->json('activities.data.0'));
            $this->assertSame('A line of version 7.', $this->getJson('/api/activities?per_page=10&type=Server')->json('activities.data.0.content'));

            Sanctum::actingAs($admin->fresh());
            $who = strtr($say['Customer :name (#:id)'], [':name' => 'Ann (:changes)', ':id' => (string) $ann->id]);
            $this->assertSame(strtr($say[':who changed: :changes.'], [':who' => $who, ':changes' => $list]), $this->getJson('/api/admin/activities?per_page=10')->assertOk()->json('activities.data.0.content'));
        }
        $this->flushHeaders();
        Sanctum::actingAs($admin->fresh());
        $this->assertSame($english, $this->getJson("/api/admin/users/{$ann->id}/activities?per_page=10&type=Account")->assertOk()->json('activities.data.0.content'));
    }

    public function test_how_long_ago(): void
    {
        Carbon::setTestNow('2026-06-10 10:00:00');
        $ann = User::factory()->create(['timezone' => 'Asia/Kolkata']);
        $ticket = $ann->tickets()->create(['title' => 'The theme is saved.', 'department' => 'x']);
        Carbon::setTestNow('2026-06-10 13:00:00');
        foreach (['en' => '3 hours ago', 'de' => 'vor 3 Stunden', 'fr' => 'il y a 3 heures'] as $language => $text) {
            Sanctum::actingAs($ann);
            $row = $this->withHeader('X-Language', $language)->getJson('/api/user/tickets')->assertOk();
            $this->assertStringContainsString($text, json_encode($row->json(), JSON_UNESCAPED_UNICODE));
            $this->assertStringContainsString($ticket->title, $row->getContent());
        }
        Carbon::setTestNow();
    }

    /** Other answers are passed on exactly as they were. */
    public function test_nothing_else_changes(): void
    {
        $ann = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $ann->id, 'agent_status' => '1']);
        foreach (['/api/me', '/api/servers', "/api/servers/{$server->id}", '/api/usage-summaries', '/api/user/tickets'] as $page) {
            Sanctum::actingAs($ann);
            $english = $this->withHeader('X-Language', 'en')->getJson($page)->assertOk()->getContent();
            $this->assertSame($english, $this->withHeader('X-Language', 'ja')->getJson($page)->assertOk()->getContent(), $page);
        }
    }
}
