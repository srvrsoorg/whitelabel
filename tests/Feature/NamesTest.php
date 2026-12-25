<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PromoCodeController;
use App\Models\Admin\SiteSetting;
use App\Models\Billing\PromoCode;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\NameRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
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
}
