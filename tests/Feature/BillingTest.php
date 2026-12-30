<?php

namespace Tests\Feature;

use App\Jobs\Subscription\CreditReminder;
use App\Jobs\Subscription\DeductHourlyCharges;
use App\Mail\User\CreditReminder\CreditReminder as FirstReminder;
use App\Mail\User\CreditReminder\SecondCreditReminderMail;
use App\Mail\User\CreditReminder\ServerDeletionMail;
use App\Mail\User\SendWalletReminder;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Admin\Tax;
use App\Models\Billing\PromoCode;
use App\Models\Server\Server;
use App\Models\Server\Subscription;
use App\Models\User;
use App\Repositories\Server\ServerRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What customers pay: whole hours, never less than nothing. */
class BillingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        // June has 30 days = 720 hours: a server of 72 a month costs 0.1 an hour.
        Carbon::setTestNow('2026-06-10 10:00:00');
        BillingDetail::create(['billing_mode' => 'prepaid', 'due_days' => 6, 'retention_period' => 4, 'currency' => 'USD', 'currency_symbol' => '$']);
        $this->user = User::factory()->create(['credits' => 100, 'country_code' => 'IN', 'region_code' => 'GJ'])->refresh();
        $server = Server::factory()->create(['user_id' => $this->user->id]);
        $provider = CloudProvider::create(['provider' => 'vultr', 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $provider->id, 'region' => 'x', 'ram' => '1', 'disk' => '1', 'size_slug' => 'x'])->save();
        $this->subscription = Subscription::create(['user_id' => $this->user->id, 'server_id' => $server->id, 'plan_id' => $plan->id, 'monthly_price' => 72]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function charge(): void
    {
        (new DeductHourlyCharges($this->subscription->fresh()))->handle();
    }

    private function assertPaid(float $amount, string $until): void
    {
        $summary = $this->subscription->usageSummaries()->sole();
        $this->assertEqualsWithDelta(100 - $amount, (float) $this->user->fresh()->credits, 0.0001);
        $this->assertEqualsWithDelta($amount, (float) $summary->deduct_amount, 0.0001);
        $this->assertSame($until, (string) $summary->last_deduct_at);
    }

    public function test_the_first_run_charges_one_hour(): void
    {
        $this->charge();

        $this->assertPaid(0.1, '2026-06-10 10:00:00');
    }

    public function test_a_month_costs_the_price_of_the_month(): void
    {
        foreach ([4, 5, 10] as $price) {
            $this->subscription->usageSummaries()->delete();
            $this->subscription->update(['monthly_price' => $price]);
            $this->user->fresh()->update(['credits' => 100]);
            for ($hour = 0; $hour < 720; $hour++) {
                Carbon::setTestNow(Carbon::parse('2026-06-01 00:59:00')->addHours($hour));
                $this->charge();
            }
            $this->assertEqualsWithDelta(100 - $price, (float) $this->user->fresh()->credits, 0.0001);
            $this->assertEqualsWithDelta($price, (float) $this->subscription->usageSummaries()->sole()->deduct_amount, 0.0001);
        }
    }

    public function test_a_new_price_counts_from_its_hour(): void
    {
        foreach (range(1, 10) as $hour) {
            Carbon::setTestNow(Carbon::parse('2026-06-10 10:00:00')->addHours($hour));
            if ($hour === 6) {
                $this->subscription->update(['monthly_price' => 144]);
            }
            $this->charge();
        }

        // Five hours of 0.1 and five of 0.2.
        $this->assertEqualsWithDelta(1.5, (float) $this->subscription->usageSummaries()->sole()->deduct_amount, 0.0001);
    }

    public function test_a_late_queue_with_several_jobs_charges_an_hour_once(): void
    {
        $locked = 0;
        DB::listen(function ($query) use (&$locked) {
            $locked += (int) (str_contains($query->sql, 'subscriptions') && str_ends_with($query->sql, 'for update'));
        });
        $jobs = [new DeductHourlyCharges($this->subscription->fresh()), new DeductHourlyCharges($this->subscription->fresh()), new DeductHourlyCharges($this->subscription->fresh())];
        array_map(fn ($job) => $job->handle(), $jobs);

        $this->assertPaid(0.1, '2026-06-10 10:00:00');
        $this->assertSame(3, $locked, 'Each job waits for the one before.');
    }

    public function test_no_hour_is_lost_when_the_panel_is_off_at_the_end_of_a_month(): void
    {
        Carbon::setTestNow('2026-06-30 20:00:00');
        $this->charge();
        Carbon::setTestNow('2026-07-01 06:00:00');
        $this->charge();
        $this->charge();

        // One in June, ten after it at the hourly price of July.
        $this->assertSame(['0.100', '0.968'], $this->subscription->usageSummaries()->orderBy('id')->pluck('deduct_amount')->all());
        $this->assertEqualsWithDelta(98.932, (float) $this->user->fresh()->credits, 0.0001);
    }

    public function test_a_clock_that_went_back_charges_nothing(): void
    {
        $this->charge();
        Carbon::setTestNow('2026-06-10 04:00:00');
        $this->charge();

        $this->assertPaid(0.1, '2026-06-10 10:00:00');
    }

    public function test_the_database_uses_the_clock_of_the_panel(): void
    {
        $this->assertSame('+00:00', DB::selectOne('select @@session.time_zone as zone')->zone);
    }

    public function test_an_hour_that_is_not_over_costs_nothing(): void
    {
        $this->charge();
        foreach (['10:01', '10:30', '10:59'] as $time) {
            Carbon::setTestNow("2026-06-10 $time:59");
            $this->charge();
        }

        $this->assertPaid(0.1, '2026-06-10 10:00:00');
    }

    public function test_only_whole_hours_are_charged_and_the_rest_is_kept(): void
    {
        $this->charge();
        Carbon::setTestNow('2026-06-10 13:45:00');
        $this->charge();
        $this->assertPaid(0.4, '2026-06-10 13:00:00');

        Carbon::setTestNow('2026-06-10 14:00:00');
        $this->charge();
        $this->assertPaid(0.5, '2026-06-10 14:00:00');
    }

    public function test_the_pages_show_whole_hours(): void
    {
        $this->charge();
        Carbon::setTestNow('2026-06-10 13:45:00');
        $this->charge();
        Sanctum::actingAs($this->user);

        $this->assertSame(4, $this->getJson('/api/usage-summaries')->assertOk()->json('usageSummaries.data.0.hours'));
        $this->assertSame(4, app(ServerRepository::class)->getServer($this->subscription->server)['server']->subscription->total_hours);
    }

    public function test_an_administrator_elsewhere_sees_the_same_hours(): void
    {
        $this->user->update(['timezone' => 'Asia/Kolkata']);
        $this->charge();
        $admin = User::factory()->create(['role' => 'administrator', 'timezone' => 'America/New_York']);
        foreach ([[$this->user, '/api/usage-summaries', '2026-06-10 15:30:00', '2026-06-10 14:30:00'], [$admin, "/api/admin/users/{$this->user->id}/usage-summaries", '2026-06-10 06:00:00', '2026-06-10 05:00:00']] as [$reader, $page, $until, $since]) {
            Sanctum::actingAs($reader);
            $row = $this->getJson($page)->assertOk()->json('usageSummaries.data.0');
            // Both times are those of the person who reads them.
            $this->assertSame([1, $until, $since], [$row['hours'], $row['last_deduct_at'], $row['created_at']]);
            $this->assertSame(1, app(ServerRepository::class)->getServer($this->subscription->server)['server']->subscription->total_hours);
        }
    }

    public function test_a_clock_change_adds_no_hour(): void
    {
        // Berlin goes from 2 to 3 o'clock on 29 March 2026.
        $this->user->update(['timezone' => 'Europe/Berlin']);
        Carbon::setTestNow('2026-03-29 00:30:00');
        $this->charge();
        Carbon::setTestNow('2026-03-29 03:30:00');
        $this->charge();
        Sanctum::actingAs($this->user->fresh());

        $this->assertSame(4, $this->getJson('/api/usage-summaries')->assertOk()->json('usageSummaries.data.0.hours'));
        $this->assertSame(4, app(ServerRepository::class)->getServer($this->subscription->server)['server']->subscription->total_hours);
    }

    public function test_reminders_go_out_every_second_day_and_never_twice(): void
    {
        $this->user->creditReminders()->create([
            'server_id' => $this->subscription->server_id, 'subscription_id' => $this->subscription->id,
            'started_at' => '2026-06-10 10:00:00', 'due_at' => '2026-06-16 10:00:00', 'end_at' => '2026-06-20 10:00:00',
        ]);
        $sent = [];
        foreach (range(10, 19) as $day) {
            Mail::fake();
            Carbon::setTestNow("2026-06-$day 08:00:00");
            (new CreditReminder($this->user))->handle();
            foreach ([FirstReminder::class => 'first', SecondCreditReminderMail::class => 'second', ServerDeletionMail::class => 'deleted'] as $mail => $name) {
                foreach (Mail::queued($mail) as $ignored) {
                    $sent[] = "$day $name";
                }
            }
        }

        $this->assertSame(['10 first', '12 first', '14 first', '16 second', '18 second'], $sent);
    }

    public function test_a_promo_code_is_active_until_it_ends(): void
    {
        Sanctum::actingAs($this->user);
        $code = PromoCode::create(['type' => 'discount', 'code' => 'SAVE10', 'discount' => 10, 'customer_type' => 'all']);
        $active = fn () => $this->postJson('/api/user/transactions/checkout', ['credits' => 50, 'promo_code' => 'SAVE10'])->assertOk()->json('promo_code.active');

        $this->assertTrue($active());
        $code->update(['expires_at' => '2026-06-12 10:00:00']);
        $this->assertTrue($active());
        $code->update(['expires_at' => '2026-06-10 09:00:00']);
        $this->postJson('/api/user/transactions/checkout', ['credits' => 50, 'promo_code' => 'SAVE10'])->assertStatus(422);
    }

    public function test_checkout_adds_discount_and_tax(): void
    {
        Sanctum::actingAs($this->user);
        PromoCode::create(['type' => 'discount', 'code' => 'SAVE10', 'discount' => 12.5, 'customer_type' => 'all']);
        Tax::forceCreate(['type' => 'country', 'country' => 'India', 'country_code' => 'IN', 'region_code' => 'all', 'region' => 'all', 'label' => 'GST', 'tax' => 18]);

        $this->postJson('/api/user/transactions/checkout', ['credits' => 50, 'promo_code' => 'SAVE10'])->assertOk()
            ->assertJsonPath('checkout.discount_amount', 6.25)
            ->assertJsonPath('checkout.base_amount', 43.75)
            ->assertJsonPath('checkout.tax_amount', 7.875)
            ->assertJsonPath('checkout.final_amount', 51.625);
    }

    /** @return array<string, array{array<string, array<int, float>>, float, array<int, string>}> */
    public static function taxes(): array
    {
        // The customer is in India, Gujarat. The more exact place counts, also with 0%.
        return [
            'only the default' => [['default' => [18]], 118, ['18.00']],
            'a default of 0%' => [['default' => [0]], 100, ['0.00']],
            'the country' => [['default' => [18], 'IN all' => [5]], 105, ['5.00']],
            'the country with 0%' => [['default' => [18], 'IN all' => [0]], 100, ['0.00']],
            'the region' => [['default' => [18], 'IN all' => [5], 'IN GJ' => [9, 3]], 112, ['9.00', '3.00']],
            'the region with 0%' => [['default' => [18], 'IN all' => [5], 'IN GJ' => [0]], 100, ['0.00']],
            'the region with 0% and more' => [['default' => [18], 'IN GJ' => [0, 7]], 107, ['0.00', '7.00']],
            'another region with 0%' => [['default' => [18], 'IN all' => [5], 'IN MH' => [0]], 105, ['5.00']],
            'another country with 0%' => [['default' => [18], 'US all' => [0]], 118, ['18.00']],
            'nothing for this place' => [['US all' => [5]], 100, []],
        ];
    }

    /**
     * @param  array<string, array<int, float>>  $taxes
     * @param  array<int, string>  $applied
     */
    #[DataProvider('taxes')]
    public function test_the_most_exact_tax_counts(array $taxes, float $total, array $applied): void
    {
        foreach ($taxes as $place => $rates) {
            [$country, $region] = $place === 'default' ? [null, null] : explode(' ', $place);
            foreach ($rates as $rate) {
                Tax::create(['type' => $country ? 'country' : 'default', 'country' => $country, 'country_code' => $country, 'region' => $region, 'region_code' => $region, 'label' => 'Tax', 'tax' => $rate]);
            }
        }
        Sanctum::actingAs($this->user);

        $checkout = $this->postJson('/api/user/transactions/checkout', ['credits' => 100])->assertOk()->json('checkout');

        $this->assertEquals([$total, $total - 100], [$checkout['final_amount'], $checkout['tax_amount']]);
        $this->assertEquals($applied, array_column($checkout['tax_detail'], 'tax'));
    }

    private function daysLeft(): ?int
    {
        Sanctum::actingAs($this->user->fresh());

        return $this->getJson('/api/me')->assertOk()->json('user.credits_days_left');
    }

    public function test_how_many_days_the_credits_last(): void
    {
        // 72 a month in June: 2.4 a day.
        $this->assertSame(41, $this->daysLeft());
        $this->user->update(['credits' => 2]);
        $this->assertSame(0, $this->daysLeft());

        // Two servers, one with a price of its own.
        $this->user->update(['credits' => 100]);
        $second = $this->subscription->replicate()->fill(['monthly_price' => 28]);
        $second->server_id = Server::factory()->create(['user_id' => $this->user->id])->id;
        $second->save();
        $this->assertSame(30, $this->daysLeft());

        // A deleted server costs nothing any more, and another customer's never did.
        $second->server->delete();
        Subscription::create(['user_id' => User::factory()->create()->id, 'server_id' => $second->server_id, 'plan_id' => $second->plan_id, 'monthly_price' => 500]);
        $this->assertSame(41, $this->daysLeft());
    }

    public function test_no_days_where_they_would_say_nothing(): void
    {
        foreach ([0, -5] as $credits) {
            $this->user->update(['credits' => $credits]);
            $this->assertNull($this->daysLeft());
        }
        $this->user->update(['credits' => 100]);
        BillingDetail::query()->update(['billing_mode' => 'postpaid']);
        $this->assertNull($this->daysLeft());
        BillingDetail::query()->update(['billing_mode' => 'prepaid']);
        $this->subscription->update(['monthly_price' => 0]);
        $this->assertNull($this->daysLeft());
        $this->subscription->delete();
        $this->assertNull($this->daysLeft());
        BillingDetail::query()->delete();
        $this->assertNull($this->daysLeft());
    }

    public function test_the_low_credits_email_tells_the_days(): void
    {
        $this->user->update(['reminder_minimum_credit' => 150]);
        $html = (new SendWalletReminder($this->user->fresh(), $this->user->credits))->render();
        $this->assertStringContainsString('$150.00', $html);
        $this->assertStringContainsString('$100.00', $html);
        $this->assertMatchesRegularExpression('/enough for about <strong[^>]*>41 days/', $html);

        $this->user->update(['credits' => 2.5]);
        $this->assertMatchesRegularExpression('/enough for about <strong[^>]*>1 day</', (new SendWalletReminder($this->user->fresh(), 2.5))->render());

        $this->subscription->delete();
        $this->assertStringNotContainsString('enough for about', (new SendWalletReminder($this->user->fresh(), 2.5))->render());
    }
}
