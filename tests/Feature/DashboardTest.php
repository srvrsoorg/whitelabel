<?php

namespace Tests\Feature;

use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Billing\Transaction;
use App\Models\Server\Server;
use App\Models\Server\Subscription;
use App\Models\User;
use App\Services\DashboardNumbers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The numbers an administrator decides by. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    protected function setUp(): void
    {
        parent::setUp();
        // 21 June, 01:30 in India.
        Carbon::setTestNow('2026-06-20 20:00:00');
        $this->ann = $this->customer('2025-01-01 00:00:00', ['country_name' => 'Germany']);
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator', 'timezone' => 'Asia/Kolkata', 'country_name' => 'India']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function customer(string $created, array $more = []): User
    {
        $user = User::factory()->create($more + ['role' => 'customer']);
        DB::table('users')->where('id', $user->id)->update(['created_at' => $created]);

        return $user;
    }

    private function payment(string $ordered, ?string $paid, int $status = 1): void
    {
        $payment = Transaction::create(['user_id' => $this->ann->id, 'service' => 'x', 'base_amount' => 100, 'discount_amount' => 10, 'tax_amount' => 18, 'final_amount' => 118, 'payment_gateway' => 'Stripe', 'key' => uniqid(), 'status' => $status]);
        DB::table('transactions')->where('id', $payment->id)->update(['created_at' => $ordered, 'paid_at' => $paid]);
    }

    private function summary(string $model): array
    {
        return $this->getJson("/api/admin/dashboard/summary/{$model}")->assertOk()->json();
    }

    public function test_nothing_is_no_change(): void
    {
        $numbers = $this->summary('user');
        $this->assertEquals([0, 0, 0, 0, 1], [$numbers['user_today_percentage'], $numbers['user_last7Days_percentage'], $numbers['user_last30Days_percentage'], $numbers['user_last6Months_percentage'], $numbers['user_total']]);
        $this->assertSame([0.0, 100.0, 50.0, -100.0, -25.0], [DashboardNumbers::change(0, 0), DashboardNumbers::change(0, 3), DashboardNumbers::change(2, 3), DashboardNumbers::change(4, 0), DashboardNumbers::change(4, 3)]);
    }

    public function test_a_period_has_exactly_its_days_where_the_administrator_lives(): void
    {
        // In India: 21 June 00:00 (today), 20 June 23:59, 15 June 00:00 (7th day), 14 June 23:59, 8 June 00:00 (14th), 7 June 23:59.
        foreach (['2026-06-20 18:30:00', '2026-06-20 18:29:00', '2026-06-14 18:30:00', '2026-06-14 18:29:00', '2026-06-07 18:30:00', '2026-06-07 18:29:00'] as $created) {
            $this->customer($created);
        }
        $n = $this->summary('user');
        $this->assertSame([1, 1, 3, 2, 6], [$n['user_today'], $n['user_yesterday'], $n['user_last7Days'], $n['user_previous7Days'], $n['user_last30Days']]);
        $this->assertEquals([0, 50, 7], [$n['user_today_percentage'], $n['user_last7Days_percentage'], $n['user_total']]);

        $days = $this->getJson('/api/admin/dashboard/chart/User/sevenDay')->assertOk()->json('User_chart_data');
        $this->assertEquals(['2026-06-15' => 1, '2026-06-16' => 0, '2026-06-17' => 0, '2026-06-18' => 0, '2026-06-19' => 0, '2026-06-20' => 1, '2026-06-21' => 1], array_column($days, 'count', 'date'));
    }

    public function test_earnings_are_what_came_in_without_the_tax(): void
    {
        // Ordered yesterday, paid today; pending; refunded; paid before paid_at was kept.
        $this->payment('2026-06-19 10:00:00', '2026-06-20 19:00:00');
        $this->payment('2026-06-20 19:00:00', null, 2);
        $this->payment('2026-06-20 19:00:00', '2026-06-20 19:00:00', 3);
        $this->payment('2026-06-18 10:00:00', null);
        $n = $this->summary('transaction');
        $this->assertEquals([100, 0, 200, 200], [$n['transaction_today'], $n['transaction_yesterday'], $n['transaction_last7Days'], $n['transaction_total']]);

        $days = $this->getJson('/api/admin/dashboard/chart/Transaction/last30Days')->json('Transaction_chart_data');
        $this->assertCount(30, $days);
        $this->assertEquals(['2026-06-18' => 100, '2026-06-21' => 100], array_filter(array_column($days, 'total_amount', 'date')));
    }

    public function test_a_server_being_made_is_not_disconnected_and_a_failed_one_is_none(): void
    {
        foreach (['1', '1', '0', 'installing', 'inspecting', 'failed'] as $status) {
            Server::factory()->create(['user_id' => $this->ann->id, 'agent_status' => $status]);
        }
        $this->getJson('/api/admin/dashboard/server-connection-counts')->assertOk()->assertExactJson(['serverStatusCounts' => ['connected' => 2, 'disconnected' => 1, 'installing' => 2]]);
        $this->assertSame(5, $this->summary('server')['server_total']);
    }

    public function test_the_other_numbers(): void
    {
        $this->customer('2026-06-01 00:00:00', ['country_name' => 'France']);
        $this->customer('2026-06-01 00:00:00', ['country_name' => 'France']);
        $countries = $this->getJson('/api/admin/dashboard/users-by-country')->assertOk()->assertJsonPath('totalUsers', 3)->json('usersByCountry');
        $this->assertEquals([['France', 66.67], ['Germany', 33.33]], array_map(fn ($row) => [$row['country_name'], $row['percentage']], $countries));

        $cloud = CloudProvider::create(['provider' => 'vultr', 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $cloud->id, 'region' => 'x', 'ram' => '1', 'disk' => '1', 'size_slug' => 'x'])->save();
        $server = Server::factory()->create(['user_id' => $this->ann->id]);
        Subscription::create(['user_id' => $this->ann->id, 'server_id' => $server->id, 'plan_id' => $plan->id, 'monthly_price' => 12.5]);
        $this->assertEquals([12.5, 12.5, 100], [($n = $this->summary('subscription'))['subscription_total'], $n['subscription_today'], $n['subscription_today_percentage']]);
        $this->assertSame(0, $this->summary('ticket')['ticket_total']);
        foreach (['sevenDay' => 7, 'last30Days' => 30, 'sixMonth' => 182, 'thisYear' => 172] as $range => $days) {
            $chart = $this->getJson("/api/admin/dashboard/chart/subscription/{$range}")->assertOk()->assertJsonCount($days, 'Subscription_chart_data')->json('Subscription_chart_data');
            $this->assertEquals(12.5, array_sum(array_column($chart, 'total_amount')));
        }
        $this->getJson('/api/admin/dashboard/summary/password')->assertStatus(500);
        $this->getJson('/api/admin/dashboard/chart/user/ever')->assertStatus(500);
    }

    public function test_an_empty_panel_and_a_customer(): void
    {
        $this->ann->forceDelete();
        $this->getJson('/api/admin/dashboard/users-by-country')->assertOk()->assertExactJson(['totalUsers' => 0, 'usersByCountry' => []]);
        Sanctum::actingAs(User::factory()->create(['role' => 'customer']));
        $this->getJson('/api/admin/dashboard/summary/user')->assertForbidden();
    }
}
