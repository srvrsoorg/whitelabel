<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PromoCodeController;
use App\Http\Helper;
use App\Jobs\Admin\Webhook\SendWebhook;
use App\Mail\User\EmailVerification;
use App\Models\Admin\SiteSetting;
use App\Models\Admin\Webhook\Webhook;
use App\Models\Billing\PromoCode;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\NameRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FAQRCode\Google2FA;
use Tests\TestCase;

/** What people may write as a name or a title, and how many requests they have. */
class NamesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{mixed, bool}> */
    public static function names(): array
    {
        return [
            'plain' => ['Ann Lee', true], 'O\'Brien' => ["Pat O'Brien", true], 'typed on a phone' => ['Pat O’Brien', true],
            'hyphen' => ['Anne-Marie', true], 'company' => ['ACME Ltd.', true], 'and' => ['Smith & Sons, Inc.', true], 'number' => ['Shop 24', true],
            'initials' => ['J.R. Smith', true], 'Gujarati' => ['દિપાલી', true], 'accent' => ['José Ñandú', true],
            'address' => ['Win at evil.com', false], 'link' => ['http://evil', false], 'tag' => ['<b>Ann</b>', false], 'markdown' => ['[Ann](x)', false],
            'two lines' => ["Ann\nLee", false], 'line at the end' => ["Ann\n", false], 'formula' => ['=1+1', false], 'minus first' => ['-1', false], 'list' => [['Ann'], false],
        ];
    }

    #[DataProvider('names')]
    public function test_a_name(mixed $name, bool $good): void
    {
        $this->assertSame($good, validator(['name' => $name], ['name' => [new NameRule]])->passes());
    }

    public function test_the_forms_take_real_names(): void
    {
        Mail::fake();
        SiteSetting::create(['sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'x', 'color_code' => '159C8C']);
        $admin = User::factory()->create(['role' => 'administrator']);
        Sanctum::actingAs(User::factory()->create());
        // Only the field that is asked about: the rest of a form has its own errors.
        $this->patchJson('/api/billing-details', ['name' => 'ACME Ltd.'])->assertStatus(422)->assertJsonMissingValidationErrors('name');
        $this->patchJson('/api/billing-details', ['name' => 'Win at evil.com'])->assertJsonValidationErrorFor('name');
        $this->postJson('/api/user/tickets', ['title' => "My site doesn't open! (error 500)", 'department' => 'Technical', 'description' => 'x'])->assertOk();
        $this->assertSame("My site doesn't open! (error 500)", Ticket::sole()->title);
        $this->postJson('/api/user/tickets', ['title' => "a\nb", 'department' => 'x', 'description' => 'x'])->assertJsonValidationErrorFor('title');

        Sanctum::actingAs($admin);
        $site = ['sa_org_id' => 12, 'tag_line' => 'x', 'color_code' => '159C8C'];
        $this->patchJson('/api/admin/site-setting', ['app_name' => 'Ravi Cloud 24'] + $site)->assertOk();
        $this->assertSame('Ravi Cloud 24', SiteSetting::sole()->app_name);
        $this->patchJson('/api/admin/site-setting', ['app_name' => '<b>x</b>'] + $site)->assertJsonValidationErrorFor('app_name');
    }

    public function test_the_uses_of_a_promo_code_are_readable(): void
    {
        $this->assertSame('Limited (5 uses)', app(PromoCodeController::class)->getUsage(new PromoCode(['usable' => 7, 'usage' => 2])));
    }

    public function test_the_number_of_requests(): void
    {
        $this->getJson('/api/site-setting')->assertHeader('X-RateLimit-Limit', '120');
        $token = User::factory()->create()->createToken('x')->plainTextToken;
        $this->withToken($token)->getJson('/api/me')->assertOk()->assertHeader('X-RateLimit-Limit', '300');
    }

    /** @return array<string, array{string, string}> */
    public static function titles(): array
    {
        return [
            'one word' => ['RaviCloud', 'RaviCloud'], 'spaces' => ['Ravi Cloud 24', 'Ravi-Cloud-24'], 'signs' => ["Ravi's & Sons Ltd.", 'Ravi-s-Sons-Ltd'],
            'accent' => ['Café Nuage', 'Cafe-Nuage'], 'only signs' => ['&&&', 'Hosting'], 'long' => [str_repeat('Ravi ', 40), 'Ravi-Ravi-Ravi-Ravi-Ravi-Ravi-Ravi-Ravi'],
        ];
    }

    #[DataProvider('titles')]
    public function test_the_product_name_at_the_cloud_companies(string $title, string $plain): void
    {
        config(['app.title' => $title]);

        $this->assertSame($plain, Helper::plainTitle());
        // What AWS takes as the name of a key, the strictest of them.
        $this->assertMatchesRegularExpression('/\A\w[\w\-]*\w\z/', Helper::generateUniqueSshKeyName());
    }

    public function test_a_language_without_latin_letters_still_gives_a_name(): void
    {
        config(['app.title' => 'રવિ ક્લાઉડ']);
        $this->assertMatchesRegularExpression('/\A[A-Za-z0-9][A-Za-z0-9-]*\z/', Helper::plainTitle());
    }

    public function test_the_name_in_a_webhook_an_email_and_the_app_code(): void
    {
        config(['app.title' => "Ravi's & Sons 24"]);
        $job = new SendWebhook(new Webhook, null, ['event' => ['type' => 'Server', 'action' => 'Created']]);
        $this->assertSame('Ravi-s-Sons-24/Webhook', (fn () => $this->getHeaders())->call($job)['User-Agent']);

        $ann = User::factory()->create(['name' => "Pat O'Brien"]);
        $mail = new EmailVerification($ann, 'TOK');
        $mail->assertHasSubject("Confirm your email address for Ravi's & Sons 24");
        $mail->assertSeeInText("Hello Pat O'Brien");
        $mail->assertSeeInText("Ravi's & Sons 24");
        $mail->assertSeeInHtml("Ravi's &amp; Sons 24", false);

        $url = (new Google2FA)->getQRCodeUrl(config('app.title'), $ann->email, 'SECRET');
        $this->assertStringContainsString('issuer=Ravi%27s%20%26%20Sons%2024&', $url);
    }
}
