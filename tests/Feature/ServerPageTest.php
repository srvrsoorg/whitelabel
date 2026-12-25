<?php

namespace Tests\Feature;

use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\ServerInstance;
use App\Models\Server\Subscription;
use App\Models\User;
use App\Services\Server\CloudMachines;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The page of one server: its details, its price and the restart. */
class ServerPageTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    /** @var array<int, array{string, string, array<string, mixed>}> */
    private array $asked = [];

    /** @var array{int, array<string, mixed>}|null null: no connection */
    private ?array $cloud = [204, []];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-20 12:00:00');
        $this->ann = User::factory()->create(['credits' => 100, 'timezone' => 'Asia/Kolkata']);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->asked[] = [$request->method(), $request->url(), $request->data()];

            return $this->cloud === null ? Http::failedConnection() : Http::response($this->cloud[1], $this->cloud[0]);
        });
        Sanctum::actingAs($this->ann);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<string, mixed>  $attributes */
    private function server(array $attributes = [], string $provider = 'vultr'): Server
    {
        $cloud = CloudProvider::firstOrCreate(['provider' => $provider], ['access_key' => 'CLOUDKEY', 'access_secret' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $cloud->id, 'region' => 'blr', 'region_code' => 'IN', 'cores' => 2, 'ram' => '4096', 'disk' => '80', 'size_slug' => 'x', 'server_price' => 7.77, 'price_per_month' => 20])->save();
        $machine = ServerInstance::create(['cloud_provider_id' => $cloud->id, 'instance_id' => '4711', 'name' => 'shop-x1', 'version' => '24', 'key' => 'k', 'region' => 'blr']);

        return Server::factory()->create($attributes + ['user_id' => $this->ann->id, 'provider_name' => $provider, 'server_instance_id' => $machine->id, 'plan_id' => $plan->id, 'agent_status' => '1', 'key' => 'secret-key']);
    }

    private function charge(Server $server): Subscription
    {
        $subscription = Subscription::create(['user_id' => $this->ann->id, 'server_id' => $server->id, 'plan_id' => $server->plan_id, 'monthly_price' => 12.5]);
        foreach ([['2026-05-30 10:00:00', '2026-06-01 00:00:00', 1.004], ['2026-06-01 00:00:00', '2026-06-20 11:30:00', 8.25]] as [$from, $to, $amount]) {
            DB::table('usage_summaries')->insert(['user_id' => $this->ann->id, 'server_id' => $server->id, 'subscription_id' => $subscription->id, 'server_name' => 'x', 'server_ip' => 'x', 'deduct_amount' => $amount, 'last_deduct_at' => $to, 'created_at' => $from, 'updated_at' => $to]);
        }

        return $subscription;
    }

    private function unpaid(Server $server, string $due): void
    {
        $this->ann->creditReminders()->create(['server_id' => $server->id, 'subscription_id' => $this->charge($server)->id, 'started_at' => '2026-06-10', 'due_at' => $due, 'end_at' => '2026-06-25']);
    }

    public function test_the_page_shows_the_plan_and_what_it_costs(): void
    {
        $server = $this->server();
        $this->charge($server);
        // Not sold any more, and dearer: this customer keeps both.
        $server->plan->update(['price_per_month' => 99]);
        $server->plan->delete();

        $response = $this->getJson("/api/servers/{$server->id}")->assertOk()->assertJsonPath('server.name', $server->name);

        $this->assertEquals([
            'status' => 'online',
            'location' => ['code' => 'blr', 'country_code' => 'IN'],
            'plan' => ['cores' => 2, 'ram_mb' => 4096, 'disk_gb' => 80],
            'cost' => ['monthly' => 12.5, 'until_now' => 9.25, 'hours' => 505, 'since' => '2026-05-30T10:00:00+00:00'],
            'restarting' => false,
            'can' => ['open' => true, 'restart' => true, 'upgrade' => true, 'delete' => true],
            'upgrade' => null,
        ], $response->json('page'));
        $this->assertStringNotContainsString('secret-key', $response->getContent());
        $this->assertStringNotContainsString('7.77', $response->getContent());
    }

    public function test_a_server_in_every_state(): void
    {
        $page = fn (Server $server) => $this->getJson("/api/servers/{$server->id}")->assertOk()->json('page');

        foreach (['1' => ['online', true], '0' => ['offline', true], 'installing' => ['installing', false], 'failed' => ['failed', false]] as $agent => [$status, $can]) {
            $this->assertEquals([$status, ['open' => $can, 'restart' => $can]], [($p = $page($this->server(['agent_status' => (string) $agent])))['status'], array_slice($p['can'], 0, 2)]);
            $this->assertSame([null, 0, null], [$p['cost']['monthly'], $p['cost']['hours'], $p['cost']['since']]);
        }

        $old = $this->server(['server_instance_id' => null, 'plan_id' => null]);
        $this->assertEquals([null, ['open' => true, 'restart' => false]], [($p = $page($old))['plan'], array_slice($p['can'], 0, 2)]);

        $this->unpaid($late = $this->server(), '2026-06-16');
        $this->assertEquals(['unpaid', ['open' => false, 'restart' => false]], [($p = $page($late))['status'], array_slice($p['can'], 0, 2)]);
        $this->unpaid($reminded = $this->server(), '2026-06-21');
        $this->assertEquals(['online', ['open' => true, 'restart' => true]], [($p = $page($reminded))['status'], array_slice($p['can'], 0, 2)]);
    }

    /** @return array<string, array{string, string, array<string, string>}> */
    public static function clouds(): array
    {
        return [
            'vultr' => ['vultr', 'https://api.vultr.com/v2/instances/4711/reboot', []],
            'hetzner' => ['hetzner', 'https://api.hetzner.cloud/v1/servers/4711/actions/reboot', []],
            'linode' => ['linode', 'https://api.linode.com/v4/linode/instances/4711/reboot', []],
            'digitalocean' => ['digitalocean', 'https://api.digitalocean.com/v2/droplets/4711/actions', ['type' => 'reboot']],
        ];
    }

    /** @param  array<string, string>  $data */
    #[DataProvider('clouds')]
    public function test_a_restart_at_every_cloud_company(string $provider, string $url, array $data): void
    {
        $server = $this->server(provider: $provider);
        $this->postJson("/api/servers/{$server->id}/restart")->assertOk();

        $this->assertSame([['POST', $url, $data]], $this->asked);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer CLOUDKEY'));
        $this->assertSame('Restart', $this->ann->activities()->latest('id')->value('action'));

        // Gone there: good for a deletion, not for a restart.
        $this->cloud = [404, []];
        $this->assertSame('Error 404', app(CloudMachines::class)->restart($server->serverInstance));
        $this->assertNull(app(CloudMachines::class)->delete($server->serverInstance));
    }

    public function test_only_one_restart_at_a_time(): void
    {
        [$server, $other] = [$this->server(), $this->server()];
        $this->postJson("/api/servers/{$server->id}/restart")->assertOk();
        $this->postJson("/api/servers/{$server->id}/restart")->assertStatus(409)->assertJsonPath('message', 'This server is already restarting. Please wait two minutes.');
        $this->assertCount(1, $this->asked);
        $page = $this->getJson("/api/servers/{$server->id}")->json('page');
        $this->assertSame([true, false], [$page['restarting'], $page['can']['restart']]);
        $this->postJson("/api/servers/{$other->id}/restart")->assertOk();

        Carbon::setTestNow(now()->addSeconds(121));
        $this->assertFalse($this->getJson("/api/servers/{$server->id}")->json('page.restarting'));
        $this->postJson("/api/servers/{$server->id}/restart")->assertOk();
    }

    public function test_a_refused_restart_can_be_tried_again_and_keeps_the_reason_inside(): void
    {
        $server = $this->server();
        foreach ([[401, ['error' => 'Invalid API token.']], null] as $answer) {
            $this->cloud = $answer;
            $message = $this->postJson("/api/servers/{$server->id}/restart")->assertStatus(409)->json('message');
            $this->assertStringContainsString('could not be restarted', $message);
            $this->assertStringNotContainsString('token', $message);
        }
        $this->assertSame(0, $this->ann->activities()->where('action', 'Restart')->count());

        $this->cloud = [204, []];
        $this->postJson("/api/servers/{$server->id}/restart")->assertOk();
    }

    public function test_who_may_not_restart(): void
    {
        $this->unpaid($unpaid = $this->server(), '2026-06-16');
        foreach ([$unpaid, $this->server(['agent_status' => 'installing']), $this->server(['agent_status' => 'failed']), $this->server(['server_instance_id' => null])] as $server) {
            $this->postJson("/api/servers/{$server->id}/restart")->assertStatus(409);
        }
        $strangers = $this->server(['user_id' => User::factory()->create()->id]);
        $this->postJson("/api/servers/{$strangers->id}/restart")->assertForbidden();
        $this->getJson("/api/servers/{$strangers->id}")->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/servers/{$unpaid->id}/restart")->assertUnauthorized();

        $this->assertSame([], $this->asked);
    }
}
