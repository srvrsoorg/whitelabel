<?php

namespace Tests\Feature;

use App\Mail\User\PasswordChanged;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Values no page sends, and what may never be saved. */
class WrongValuesTest extends TestCase
{
    use RefreshDatabase;

    private const HOME = ['name' => 'Ann Lee', 'country_name' => 'India', 'country_code' => 'IN', 'region_name' => 'Gujarat', 'region_code' => 'GJ', 'timezone' => 'Asia/Kolkata'];

    private const PLAN = ['slug' => 's1', 'is_visible' => true, 'name' => 'standard', 'cpu_core' => 1, 'ram_size_in_mb' => 2048, 'disk_size_in_gb' => 50, 'price' => 5, 'amount' => 9];

    public function test_a_plan_on_sale_has_a_price(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $company = CloudProvider::create(['provider' => 'vultr', 'access_key' => 'x', 'key' => 'x']);
        $save = fn (array $plan) => $this->postJson("/api/admin/cloud-providers/{$company->id}/plans", ['region' => 'blr', 'region_code' => 'IN', 'plans' => [$plan]]);

        foreach ([['amount' => -5], ['amount' => null], ['amount' => ''], ['amount' => 'abc'], ['amount' => 1e9], ['price' => null], ['cpu_core' => 0], ['ram_size_in_mb' => 'abc'], ['disk_size_in_gb' => [1]], ['slug' => ['x']]] as $wrong) {
            $save($wrong + self::PLAN)->assertStatus(422);
        }
        $save(array_diff_key(self::PLAN, ['amount' => 1]))->assertStatus(422)->assertJsonPath('errors.plans.0', 'Please enter a price for every plan that is on sale.');
        $this->assertSame(0, Plan::count());

        // One that is not on sale needs none.
        $save(['is_visible' => false, 'amount' => null] + self::PLAN)->assertOk();
        $save(self::PLAN)->assertOk();
        $this->assertSame(9.0, (float) Plan::sole()->price_per_month);
    }

    public function test_a_price_of_a_server_is_never_below_zero(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $server = Server::factory()->create(['user_id' => User::factory()->create()->id]);
        $company = CloudProvider::create(['provider' => 'vultr', 'access_key' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $company->id, 'region' => 'x', 'ram' => '2048', 'disk' => '1', 'size_slug' => 'x'])->save();
        $subscription = Subscription::create(['user_id' => $server->user_id, 'server_id' => $server->id, 'plan_id' => $plan->id, 'monthly_price' => 10]);
        $save = fn ($amount) => $this->patchJson("/api/admin/users/{$server->user_id}/servers/{$server->id}/subscriptions/{$subscription->id}", ['amount' => $amount]);

        $save(-5)->assertJsonValidationErrors('amount');
        $save(12)->assertOk();
        $this->assertSame(12.0, (float) $subscription->fresh()->monthly_price);
        $this->postJson('/api/admin/billing-details', ['due_days' => -1, 'retention_period' => -1, 'new_registration_free_credits' => -1, 'minimum_recharge_amount' => -1])
            ->assertJsonValidationErrors(['due_days', 'retention_period', 'new_registration_free_credits', 'minimum_recharge_amount']);
    }

    public function test_the_timezone_is_a_real_one(): void
    {
        Sanctum::actingAs($user = User::factory()->create(['timezone' => 'UTC']));

        $this->patchJson('/api/user/update', ['timezone' => 'Mars/Base'] + self::HOME)->assertJsonValidationErrors('timezone');
        $this->assertSame('UTC', $user->fresh()->timezone);
        foreach (['Asia/Kolkata', 'Etc/UTC', 'UTC'] as $timezone) {
            $this->patchJson('/api/user/update', ['timezone' => $timezone] + self::HOME)->assertOk();
        }
    }

    public function test_too_long_or_not_a_text(): void
    {
        Mail::fake();
        User::factory()->create(['role' => 'administrator']);
        Sanctum::actingAs($user = User::factory()->create());
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'USD', 'currency_symbol' => '$']);

        $this->patchJson('/api/user/update', ['region_name' => str_repeat('a', 300)] + self::HOME)->assertJsonValidationErrors('region_name');
        $this->postJson('/api/user/tickets', ['title' => 'Log', 'department' => 'Technical', 'description' => str_repeat('a', 16001)])->assertJsonValidationErrors('description');
        $this->postJson('/api/user/tickets', ['title' => 'Log', 'department' => 'Technical', 'description' => str_repeat('😀', 16000)])->assertOk();
        $this->postJson("/api/user/tickets/{$user->tickets()->sole()->id}/reply", ['reply' => str_repeat('a', 16001)])->assertJsonValidationErrors('reply');
        $this->postJson('/api/user/transactions/checkout', ['credits' => ['x']])->assertStatus(422);
        $this->patchJson('/api/billing-details', ['tax_numbers' => 'x'])->assertJsonValidationErrors('tax_numbers');
    }

    public function test_the_checkout_without_a_country(): void
    {
        Sanctum::actingAs(User::factory()->create(['country_code' => null, 'region_code' => null]));
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'USD', 'currency_symbol' => '$']);

        $this->postJson('/api/user/transactions/checkout', ['credits' => 20])->assertOk();
    }

    public function test_no_backup_codes_yet(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/backup-codes')->assertOk()->assertJsonPath('backup_codes', [])->assertJsonPath('generated_at.date', null);
    }

    /** One try after the other for more than an hour: a mail server that restarts costs no email. */
    public function test_an_email_waits_for_the_mail_server(): void
    {
        config(['queue.connections.jobs' => ['driver' => 'database', 'table' => 'qa_jobs', 'queue' => 'default', 'retry_after' => 90], 'queue.default' => 'jobs']);
        DB::statement('create temporary table qa_jobs (id bigint auto_increment primary key, queue varchar(50), payload longtext, attempts int, reserved_at int null, available_at int, created_at int)');

        Mail::to('a@example.com')->queue(new PasswordChanged(User::factory()->create(), '192.0.2.1'));

        $payload = json_decode(DB::table('qa_jobs')->sole()->payload, true);
        $this->assertSame([5, '60,300,900,3600'], [$payload['maxTries'], $payload['backoff']]);
    }
}
