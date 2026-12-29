<?php

namespace Tests\Feature;

use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;
use App\Models\Server\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The administrator's pages about one server: its charges, upgrades and tickets. */
class ServerHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private Server $server;

    private Server $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ann = User::factory()->create(['role' => 'customer', 'timezone' => 'UTC']);
        $this->server = Server::factory()->create(['user_id' => $this->ann->id]);
        $this->other = Server::factory()->create(['user_id' => $this->ann->id]);
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator', 'timezone' => 'Asia/Kolkata']));
    }

    private function subscribe(Server $server): Subscription
    {
        return Subscription::create(['user_id' => $this->ann->id, 'server_id' => $server->id, 'plan_id' => $this->plan(1)->id, 'monthly_price' => 12.5]);
    }

    private function charge(Subscription $subscription, string $month, string $from, ?string $until, float $amount): int
    {
        return DB::table('usage_summaries')->insertGetId(['user_id' => $this->ann->id, 'server_id' => $subscription->server_id, 'subscription_id' => $subscription->id, 'started_at' => $month, 'created_at' => $from, 'last_deduct_at' => $until, 'deduct_amount' => $amount]);
    }

    private function plan(int $cores): Plan
    {
        $cloud = CloudProvider::firstOrCreate(['provider' => 'vultr'], ['access_key' => 'CLOUDKEY', 'access_secret' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $cloud->id, 'region' => 'blr', 'region_code' => 'IN', 'cores' => $cores, 'ram' => (string) ($cores * 2048), 'disk' => (string) ($cores * 40), 'size_slug' => "x{$cores}", 'server_price' => 7.77, 'price_per_month' => 20])->save();

        return $plan;
    }

    private function ticket(Server $server, string $title, string $created, ?string $reply, string $status = 'open'): int
    {
        $id = DB::table('tickets')->insertGetId(['user_id' => $this->ann->id, 'server_id' => $server->id, 'title' => $title, 'department' => 'Technical', 'status' => $status, 'created_at' => $created]);
        foreach (array_filter([$created, $reply]) as $at) {
            if ($reply !== null) {
                DB::table('replies')->insert(['ticket_id' => $id, 'reply' => 'x', 'created_at' => $at]);
            }
        }

        return $id;
    }

    public function test_the_charges_of_each_month_and_all_together(): void
    {
        $subscription = $this->subscribe($this->server);
        $may = $this->charge($subscription, '2026-05-01 00:00:00', '2026-05-30 10:00:00', '2026-05-31 23:00:00', 1.004);
        $june = $this->charge($subscription, '2026-06-01 00:00:00', '2026-05-31 23:00:00', '2026-06-20 11:00:00', 8.25);
        $this->charge($this->subscribe($this->other), '2026-06-01 00:00:00', '2026-06-01 00:00:00', '2026-06-20 11:00:00', 500);

        $this->getJson("/api/admin/servers/{$this->server->id}/billing")->assertOk()->assertExactJson(['billing' => [
            'subscription_id' => $subscription->id,
            'monthly_price' => 12.5,
            'total_hours' => 505,
            'total_charges' => 9.254,
            'since' => '2026-05-30 15:30:00',
            'months' => [
                ['id' => $june, 'month' => '2026-06', 'from' => '2026-06-01 04:30:00', 'until' => '2026-06-20 16:30:00', 'hours' => 468, 'amount' => 8.25],
                ['id' => $may, 'month' => '2026-05', 'from' => '2026-05-30 15:30:00', 'until' => '2026-06-01 04:30:00', 'hours' => 37, 'amount' => 1.004],
            ],
        ]]);
    }

    public function test_the_totals_are_those_of_the_details_page(): void
    {
        $subscription = $this->subscribe($this->server);
        $this->charge($subscription, '2026-05-01 00:00:00', '2026-05-30 10:00:00', '2026-06-01 00:00:00', 1.004);
        $this->charge($subscription, '2026-06-01 00:00:00', '2026-06-01 00:00:00', '2026-06-20 11:30:00', 8.25);

        $details = $this->getJson("/api/admin/servers/{$this->server->id}")->assertOk()->json('server.subscription');
        $billing = $this->getJson("/api/admin/servers/{$this->server->id}/billing")->assertOk()->json('billing');

        $this->assertEquals([$details['total_hours'], $details['total_charges'], $details['monthly_price']], [$billing['total_hours'], $billing['total_charges'], $billing['monthly_price']]);
    }

    public function test_a_server_nothing_was_charged_for(): void
    {
        $nothing = ['total_hours' => 0, 'total_charges' => 0, 'since' => null, 'months' => []];
        $this->getJson("/api/admin/servers/{$this->server->id}/billing")->assertOk()->assertExactJson(['billing' => ['subscription_id' => null, 'monthly_price' => null] + $nothing]);

        $subscription = $this->subscribe($this->server);
        $this->getJson("/api/admin/servers/{$this->server->id}/billing")->assertOk()->assertExactJson(['billing' => ['subscription_id' => $subscription->id, 'monthly_price' => 12.5] + $nothing]);
        $this->getJson("/api/admin/servers/{$this->server->id}/upgrades")->assertOk()->assertExactJson(['upgrades' => []]);
        $this->getJson("/api/admin/servers/{$this->server->id}/tickets")->assertOk()->assertJsonPath('tickets.data', [])->assertJsonPath('tickets.total', 0);
    }

    public function test_the_upgrades_with_the_reason_of_a_failed_one(): void
    {
        [$small, $big] = [$this->plan(1), $this->plan(2)];
        $row = ['server_id' => $this->server->id, 'from_plan_id' => $small->id, 'to_plan_id' => $big->id, 'old_price' => 6, 'new_price' => 12.5];
        $failed = ServerUpgrade::create($row + ['status' => 'failed', 'error' => 'The cloud account has no credit.', 'finished_at' => '2026-06-01 20:10:00']);
        $running = ServerUpgrade::create(['from_plan_id' => null, 'error' => 'Not an end yet.'] + $row + ['status' => 'running']);
        ServerUpgrade::create(['server_id' => $this->other->id] + $row + ['status' => 'finished']);
        DB::table('server_upgrades')->update(['created_at' => '2026-06-01 20:00:00']);
        // No longer sold: the row still says what it was.
        $small->delete();

        $plans = [['cores' => 1, 'ram_mb' => 2048, 'disk_gb' => 40], ['cores' => 2, 'ram_mb' => 4096, 'disk_gb' => 80]];
        $response = $this->getJson("/api/admin/servers/{$this->server->id}/upgrades")->assertOk();
        $this->assertEquals([
            ['id' => $running->id, 'status' => 'running', 'error' => null, 'from_plan' => null, 'to_plan' => $plans[1], 'old_price' => 6, 'new_price' => 12.5, 'started_at' => '2026-06-02 01:30:00', 'finished_at' => null],
            ['id' => $failed->id, 'status' => 'failed', 'error' => 'The cloud account has no credit.', 'from_plan' => $plans[0], 'to_plan' => $plans[1], 'old_price' => 6, 'new_price' => 12.5, 'started_at' => '2026-06-02 01:30:00', 'finished_at' => '2026-06-02 01:40:00'],
        ], $response->json('upgrades'));
        // What the reseller pays the cloud company is not part of it.
        $this->assertStringNotContainsString('7.77', $response->getContent());
    }

    public function test_the_tickets_of_this_server_the_newest_reply_first(): void
    {
        $new = $this->ticket($this->server, 'New', '2026-06-10 10:00:00', '2026-06-10 10:00:00', 'closed');
        $old = $this->ticket($this->server, 'Old', '2026-05-01 10:00:00', '2026-06-12 20:00:00');
        $silent = $this->ticket($this->server, 'Silent', '2026-06-15 10:00:00', null);
        $this->ticket($this->other, 'Other', '2026-06-15 10:00:00', '2026-06-15 10:00:00');

        $this->getJson("/api/admin/servers/{$this->server->id}/tickets")->assertOk()->assertJsonPath('tickets.total', 3)->assertJsonPath('tickets.data', [
            ['id' => $old, 'title' => 'Old', 'department' => 'Technical', 'status' => 'open', 'created_at' => '2026-05-01 15:30:00', 'last_reply_at' => '2026-06-13 01:30:00'],
            ['id' => $new, 'title' => 'New', 'department' => 'Technical', 'status' => 'closed', 'created_at' => '2026-06-10 15:30:00', 'last_reply_at' => '2026-06-10 15:30:00'],
            ['id' => $silent, 'title' => 'Silent', 'department' => 'Technical', 'status' => 'open', 'created_at' => '2026-06-15 15:30:00', 'last_reply_at' => null],
        ]);
        $this->getJson("/api/admin/servers/{$this->server->id}/tickets?per_page=2&page=2")->assertOk()->assertJsonCount(1, 'tickets.data')->assertJsonPath('tickets.last_page', 2)->assertJsonPath('tickets.data.0.id', $silent);
        foreach (['1000' => 100, '0' => 1, '-5' => 1, 'x' => 1] as $asked => $used) {
            $this->getJson("/api/admin/servers/{$this->server->id}/tickets?per_page={$asked}")->assertOk()->assertJsonPath('tickets.per_page', $used);
        }
        $this->getJson("/api/admin/servers/{$this->server->id}/tickets")->assertOk()->assertJsonPath('tickets.per_page', 10);
    }

    public function test_only_an_administrator_and_only_a_server_that_exists(): void
    {
        foreach (['billing', 'upgrades', 'tickets'] as $page) {
            $this->getJson("/api/admin/servers/999999/{$page}")->assertNotFound();
        }

        // Not even the customer whose server it is.
        Sanctum::actingAs($this->ann);
        $refused = $this->getJson("/api/admin/servers/{$this->server->id}")->status();
        $this->assertContains($refused, [401, 403]);
        foreach (['billing', 'upgrades', 'tickets'] as $page) {
            $this->getJson("/api/admin/servers/{$this->server->id}/{$page}")->assertStatus($refused);
        }

        $this->app['auth']->forgetGuards();
        foreach (['billing', 'upgrades', 'tickets'] as $page) {
            $this->getJson("/api/admin/servers/{$this->server->id}/{$page}")->assertUnauthorized();
        }
    }
}
