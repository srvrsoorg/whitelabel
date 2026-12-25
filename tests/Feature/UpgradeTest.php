<?php

namespace Tests\Feature;

use App\Jobs\Server\AdvanceUpgrade;
use App\Mail\Admin\Server\ServerUpgradeFailed;
use App\Mail\Server\ServerNotUpgraded;
use App\Mail\Server\ServerUpgraded;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\ServerInstance;
use App\Models\Server\ServerUpgrade;
use App\Models\Server\Subscription;
use App\Models\User;
use App\Services\Cloud\CloudResize;
use App\Services\Server\ServerUpgrades;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A bigger plan for a server. The clouds here behave as the real ones did on 24 December 2026. */
class UpgradeTest extends TestCase
{
    use RefreshDatabase;

    private const COMPANIES = ['digitalocean', 'hetzner', 'linode', 'vultr'];

    /** Hetzner's sizes have a number and a name. */
    private const HETZNER = [1 => 'small', 2 => 'big', 3 => 'wide', 4 => 'arm', 5 => 'sold-out'];

    private User $ann;

    private Server $server;

    /** @var array<int, string> "METHOD path" of everything that changes something */
    private array $changes = [];

    private string $company;

    private string $size = 'small';

    private bool $on = true;

    /** Looks until the size is there. */
    private int $busy = 0;

    private bool $asked = false;

    /** @var (Closure(string): ?array{int, array<string, mixed>})|null answers before the cloud does; [0, []] is no connection */
    private ?Closure $trouble = null;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake();
        Carbon::setTestNow('2026-06-20 12:00:00');
        User::factory()->create(['role' => 'administrator', 'email' => 'admin@example.com']);
        $this->ann = User::factory()->create(['credits' => 100, 'name' => 'Ann', 'email' => 'ann@example.com']);
        Sanctum::actingAs($this->ann);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $what = $request->method().' '.preg_replace('#^https://[^/]+/v\d/#', '', $request->url());
            if ($request->method() !== 'GET') {
                $this->changes[] = $what;
            }
            $answer = ($this->trouble ? ($this->trouble)($what) : null) ?? $this->cloud($what, $request->data());

            return $answer[0] === 0 ? Http::failedConnection() : Http::response($answer[1], $answer[0]);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{int, array<string, mixed>} */
    private function cloud(string $what, array $data): array
    {
        $isBusy = $this->asked && $this->busy > 0;
        if (preg_match('#^GET (instances/7|(servers|droplets)/7/actions/55|account/events.*)$#', $what)) {
            $this->busy -= $isBusy ? 1 : 0;
        }
        $type = fn (string $name) => ['id' => array_search($name, self::HETZNER, true), 'name' => $name, 'architecture' => $name === 'arm' ? 'arm' : 'x86', 'locations' => [['name' => 'here', 'available' => $name !== 'sold-out']]];

        return match ($what) {
            // DigitalOcean
            'GET droplets/7' => [200, ['droplet' => ['status' => $this->on ? 'active' : 'off', 'locked' => $isBusy, 'size_slug' => $this->size, 'region' => ['slug' => 'here']]]],
            'GET sizes?per_page=200' => [200, ['sizes' => array_map(fn ($slug) => ['slug' => $slug, 'available' => $slug !== 'sold-out', 'regions' => ['here']], ['small', 'big', 'wide', 's5-big', 'sold-out'])]],
            'POST droplets/7/actions' => $data['type'] === 'resize' ? $this->resize($data['size'], turnsOff: true, answer: [201, ['action' => ['id' => 55]]]) : $this->turnOn(),
            'GET droplets/7/actions/55' => [200, ['action' => ['status' => $isBusy ? 'in-progress' : 'completed']]],
            // Hetzner
            'GET servers/7' => [200, ['server' => ['status' => $isBusy ? 'rebuilding' : ($this->on ? 'running' : 'off'), 'server_type' => $type($this->size), 'location' => ['name' => 'here']]]],
            'GET server_types?per_page=50' => [200, ['server_types' => array_map($type, ['small', 'big', 'wide', 'arm', 'sold-out'])]],
            'POST servers/7/actions/shutdown' => (function () {
                $this->on = false;

                return [201, []];
            })(),
            'POST servers/7/actions/change_type' => $this->on ? [422, ['error' => ['message' => 'server must be offline']]] : $this->resize(self::HETZNER[$data['server_type']] ?? $data['server_type'], turnsOn: true, answer: [201, ['action' => ['id' => 55]]]),
            'GET servers/7/actions/55' => [200, ['action' => ['status' => $isBusy ? 'running' : 'success']]],
            'POST servers/7/actions/poweron', 'POST linode/instances/7/boot', 'POST instances/7/start' => $this->turnOn(),
            // Linode: the new size shows at once, only the event says when it is done.
            'GET linode/instances/7' => [200, ['status' => $this->on ? 'running' : 'offline', 'type' => $this->size]],
            'POST linode/instances/7/resize' => $this->resize($data['type']),
            'GET account/events?page_size=25' => [200, ['data' => [
                ...($this->asked && ! $isBusy ? [['action' => 'lassie_reboot', 'created' => now()->toDateTimeLocalString(), 'status' => 'finished', 'duration' => 1]] : []),
                ...($this->asked ? [['action' => 'linode_resize', 'created' => now()->toDateTimeLocalString(), 'status' => $isBusy ? 'started' : 'finished', 'duration' => 0]] : []),
                ['action' => 'linode_resize', 'created' => '2026-01-01T00:00:00', 'status' => 'failed', 'message' => 'an old one'],
            ]]],
            // Vultr
            'GET instances/7/upgrades?type=plans' => [200, ['upgrades' => ['plans' => ['big', 'wide']]]],
            'GET instances/7' => [200, ['instance' => ['status' => 'active', 'server_status' => $isBusy ? 'locked' : 'ok', 'power_status' => $this->on ? 'running' : 'stopped', 'plan' => $isBusy ? 'small' : $this->size]]],
            'PATCH instances/7' => $this->resize($data['plan']),
        };
    }

    /** @param  array{int, array<string, mixed>}  $answer */
    private function resize(string $size, bool $turnsOff = false, bool $turnsOn = false, array $answer = [200, []]): array
    {
        $this->asked = true;
        $this->size = $size;
        $this->on = $turnsOn || ($this->on && ! $turnsOff);

        return $answer;
    }

    /** @return array{int, array<string, mixed>} */
    private function turnOn(): array
    {
        $this->on = true;

        return [200, []];
    }

    private function given(string $company, array $plans = []): void
    {
        [$this->company, $this->size, $this->on, $this->asked, $this->busy, $this->changes, $this->trouble] = [$company, 'small', true, false, 0, [], null];
        $cloud = CloudProvider::create(['provider' => $company, 'access_key' => 'CLOUDKEY', 'access_secret' => 'x', 'key' => 'x']);
        foreach (['small' => [1, 1024, 25, 10], 'big' => [2, 4096, 80, 24]] + $plans as $slug => [$cores, $ram, $disk, $price]) {
            $made[$slug] = $this->plan($cloud, $slug, $cores, $ram, $disk, $price);
        }
        $machine = ServerInstance::create(['cloud_provider_id' => $cloud->id, 'instance_id' => '7', 'name' => 'shop-x1', 'version' => '24', 'key' => 'k', 'region' => 'here']);
        $this->server = Server::factory()->create(['user_id' => $this->ann->id, 'name' => 'my-shop', 'ip' => '192.0.2.10', 'provider_name' => $company, 'server_instance_id' => $machine->id, 'plan_id' => $made['small']->id, 'agent_status' => '1']);
        // Not the plan's price of today.
        Subscription::create(['user_id' => $this->ann->id, 'server_id' => $this->server->id, 'plan_id' => $made['small']->id, 'monthly_price' => 8]);
    }

    private function plan(CloudProvider $cloud, string $slug, int $cores, int $ram, int $disk, float $price, string $region = 'here', bool $visible = true): Plan
    {
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $cloud->id, 'region' => $region, 'cores' => $cores, 'ram' => (string) $ram, 'disk' => (string) $disk, 'size_slug' => $slug, 'price_per_month' => $price, 'visible' => $visible])->save();

        return $plan;
    }

    private function big(): Plan
    {
        return Plan::where('size_slug', 'big')->latest('id')->first();
    }

    private function order(?Plan $plan = null, ?float $price = null)
    {
        $plan ??= $this->big();

        return $this->postJson("/api/servers/{$this->server->id}/upgrade", ['plan_id' => $plan->id, 'monthly' => $price ?? $plan->price_per_month]);
    }

    /** Lets time pass until it is over. */
    private function letItRun(int $looks = 3000): ServerUpgrade
    {
        $upgrade = ServerUpgrade::latest('id')->first();
        for (; $looks > 0 && $upgrade->isRunning(); $looks--) {
            (new AdvanceUpgrade($upgrade))->handle(app(ServerUpgrades::class));
            Carbon::setTestNow(now()->addSeconds(10));
            $upgrade->refresh();
        }

        return $upgrade;
    }

    private function assertOldPlan(): void
    {
        $this->assertSame([8.0, 'small'], [(float) $this->server->subscription()->value('monthly_price'), $this->server->fresh()->plan->size_slug]);
    }

    /** @return array<string, array{string}> */
    public static function companies(): array
    {
        return array_combine(self::COMPANIES, array_map(fn (string $name) => [$name], self::COMPANIES));
    }

    /** @return array<string, array{string}> */
    public static function companiesThatSaySo(): array
    {
        return array_diff_key(self::companies(), ['vultr' => true]);
    }

    // ---- What can be chosen ------------------------------------------------

    #[DataProvider('companies')]
    public function test_only_bigger_plans_that_are_sold_and_possible_are_offered(string $company): void
    {
        $this->given($company, ['wide' => [1, 1024, 60, 14], 'smaller-disk' => [4, 8192, 20, 30], 'same' => [1, 1024, 25, 11]] + ($company === 'linode' ? [] : ['sold-out' => [8, 9999, 200, 50]]) + ['s5-big' => [3, 4096, 90, 25]]);
        $cloud = $this->big()->cloudProvider;
        $this->plan($cloud, 'big', 2, 4096, 80, 1, region: 'elsewhere');
        $this->plan($cloud, 'wide', 2, 4096, 80, 1, visible: false);
        $this->plan(CloudProvider::create(['provider' => $company, 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x']), 'big', 2, 4096, 80, 1);

        $answer = $this->getJson("/api/servers/{$this->server->id}/upgrade")->assertOk()->assertJsonPath('current', ['cores' => 1, 'ram_mb' => 1024, 'disk_gb' => 25, 'monthly' => 8])->assertJsonPath('credits', 100);

        $expected = ['wide' => 14, 'big' => 24] + ($company === 'linode' ? ['s5-big' => 25] : []);
        $this->assertEquals(array_values($expected), array_column($answer->json('plans'), 'monthly'));
        $this->assertSame([], $this->changes);
    }

    public function test_an_arm_machine_and_the_new_kind_of_droplets_stay_what_they_are(): void
    {
        foreach (['hetzner' => 'arm', 'digitalocean' => 's5-big'] as $company => $size) {
            $this->given($company, [$size => [4, 8192, 90, 30]]);
            $this->size = $size;
            $this->assertNotContains('big', app(CloudResize::class)->sizes($this->server->serverInstance));
        }
    }

    // ---- The way it goes ---------------------------------------------------

    #[DataProvider('companies')]
    public function test_an_upgrade_from_the_click_to_the_new_price(string $company): void
    {
        $this->given($company);
        $this->busy = 6;
        $this->order()->assertStatus(202);
        Queue::assertPushedOn('server', AdvanceUpgrade::class);
        $this->assertSame([], $this->changes, 'the click itself waits for nothing');

        $this->letItRun(3);
        $this->assertOldPlan();
        $page = $this->getJson("/api/servers/{$this->server->id}")->assertOk()->json('page');
        $this->assertSame(['upgrading', 'running', false, false, false, false], [$page['status'], $page['upgrade']['status'], ...array_values($page['can'])]);
        foreach ([$this->order(), $this->postJson("/api/servers/{$this->server->id}/restart"), $this->deleteJson("/api/servers/{$this->server->id}")] as $refused) {
            $refused->assertStatus(409);
        }

        $upgrade = $this->letItRun();

        $this->assertSame([ServerUpgrade::FINISHED, null], [$upgrade->status, $upgrade->error]);
        $this->assertTrue($this->on);
        $this->assertSame([24.0, 'big', 'big', 2], [(float) $this->server->subscription()->value('monthly_price'), $this->server->fresh()->plan->size_slug, $this->server->fresh()->subscription->plan->size_slug, (int) $this->server->serverInstance()->value('cpu')]);
        $this->assertSame(1, count(array_filter($this->changes, fn ($change) => preg_match('/resize|change_type|PATCH/', $change) || ($change === 'POST droplets/7/actions'))) - ($company === 'digitalocean' ? 1 : 0), 'asked once');
        $this->assertSame(['Upgrade of server my-shop (192.0.2.10) started: 2 CPU, 4 GB RAM, 80 GB disk.', 'Server my-shop (192.0.2.10) upgraded. Price per month: $24.00 (before: $8.00).'], $this->ann->activities()->where('action', 'Upgrade')->orderBy('id')->pluck('content')->all());
        $page = $this->getJson("/api/servers/{$this->server->id}")->json('page');
        $this->assertEquals(['online', 'finished', 24, ['cores' => 2, 'ram_mb' => 4096, 'disk_gb' => 80]], [$page['status'], $page['upgrade']['status'], $page['cost']['monthly'], $page['plan']]);
        Mail::assertQueued(ServerUpgraded::class, 1);
        Mail::assertQueued(ServerUpgraded::class, fn (ServerUpgraded $mail) => $mail->hasTo('ann@example.com') && str_contains($mail->render(), '$8.00 per month') && str_contains($mail->render(), '$24.00 per month') && str_contains($mail->render(), '4 GB'));
        Mail::assertNotQueued(ServerNotUpgraded::class);
        Mail::assertNotQueued(ServerUpgradeFailed::class);
    }

    // ---- What goes wrong ---------------------------------------------------

    #[DataProvider('companies')]
    public function test_a_refused_upgrade_keeps_the_price_and_tells_the_administrator(string $company): void
    {
        $this->given($company);
        $this->order()->assertStatus(202);
        $this->trouble = fn (string $what) => preg_match('/resize|change_type|PATCH|POST droplets/', $what) && $this->on === ($company !== 'hetzner') ? [422, ['message' => 'Account limit reached', 'error' => ['message' => 'Account limit reached'], 'errors' => [['reason' => 'Account limit reached']]]] : null;

        $upgrade = $this->letItRun();

        $this->assertSame(ServerUpgrade::FAILED, $upgrade->status);
        $this->assertTrue($this->on, 'the server runs again');
        $this->assertOldPlan();
        Mail::assertQueued(ServerUpgradeFailed::class, 1);
        Mail::assertQueued(ServerNotUpgraded::class, 1);
        $this->assertSame('Upgrade of server my-shop (192.0.2.10) failed. Its plan and its price stay the same.', $this->ann->activities()->latest('id')->value('content'));
        Mail::assertQueued(ServerNotUpgraded::class, fn (ServerNotUpgraded $mail) => $mail->hasTo('ann@example.com') && ! str_contains($mail->render(), 'limit reached') && ! str_contains($mail->render(), 'Account limit') && str_contains($mail->render(), 'is running with its old plan'));
        Mail::assertNotQueued(ServerUpgraded::class);
        Mail::assertQueued(ServerUpgradeFailed::class, fn (ServerUpgradeFailed $mail) => $mail->hasTo('admin@example.com') && str_contains($mail->render(), 'Account limit reached (422)') && str_contains($mail->render(), "The customer's server is running."));
        $page = $this->getJson("/api/servers/{$this->server->id}");
        $this->assertStringNotContainsString('limit', $page->getContent());
        $this->assertSame([true, 'failed'], [$page->json('page.can.upgrade'), $page->json('page.upgrade.status')]);
    }

    /** Vultr has no such answer: its machine keeps the old size. */
    #[DataProvider('companiesThatSaySo')]
    public function test_it_goes_wrong_in_the_middle(string $company): void
    {
        $this->given($company);
        $this->order();
        $this->trouble = function (string $what) {
            if (! $this->asked) {
                return null;
            }
            $this->size = 'small';

            return match (true) {
                str_ends_with($what, 'actions/55') => [200, ['action' => ['status' => $this->company === 'hetzner' ? 'error' : 'errored', 'error' => ['message' => 'Broken.']]]],
                str_contains($what, 'account/events') => [200, ['data' => [['action' => 'linode_resize', 'created' => now()->toDateTimeLocalString(), 'status' => 'failed', 'message' => 'Broken.']]]],
                default => null,
            };
        };
        $upgrade = $this->letItRun();

        $this->assertSame(ServerUpgrade::FAILED, $upgrade->status);
        $this->assertTrue($this->on);
        $this->assertOldPlan();
    }

    #[DataProvider('companies')]
    public function test_a_lost_connection_at_any_moment_changes_nothing(string $company): void
    {
        $this->given($company);
        $this->busy = 4;
        $this->order();
        $count = 0;
        // Every second question gets no answer; what was asked for may have happened all the same.
        $this->trouble = function (string $what) use (&$count) {
            if (++$count % 2 === 0) {
                return null;
            }
            if (preg_match('/resize|change_type|PATCH|"resize"/', $what)) {
                $this->resize('big');
            }

            return $count % 3 === 0 ? [503, []] : [0, []];
        };
        $this->letItRun(40);
        $this->trouble = null;
        $upgrade = $this->letItRun();

        // Either it was done, and is paid; or it was not, and is not.
        $this->assertFalse($upgrade->isRunning());
        $upgrade->status === ServerUpgrade::FINISHED ? $this->assertSame('big', $this->size) : $this->assertOldPlan();
        $this->assertSame($upgrade->status === ServerUpgrade::FINISHED ? 24.0 : 8.0, (float) $this->server->subscription()->value('monthly_price'));
        $this->assertTrue($this->on);
    }

    public function test_linode_restarts_the_machine_after_it_says_finished(): void
    {
        $this->given('linode');
        $machine = $this->server->serverInstance;
        $began = now();
        // The real times of 24 December.
        $events = fn (?string $reboot, ?string $boot) => array_values(array_filter([
            $boot ? ['action' => 'lish_boot', 'status' => $boot, 'created' => '2026-06-20T12:03:32', 'duration' => 0] : null,
            $reboot ? ['action' => 'lassie_reboot', 'status' => $reboot, 'created' => '2026-06-20T12:03:27', 'duration' => 0] : null,
            ['action' => 'linode_resize', 'status' => 'finished', 'created' => '2026-06-20T12:00:27', 'duration' => 185.0],
            ['action' => 'linode_reboot', 'status' => 'finished', 'created' => '2026-06-20T11:59:30', 'duration' => 30.0],
        ]));
        $see = function (string $at, ?string $reboot, ?string $boot) use ($machine, $began, $events): string {
            Carbon::setTestNow("2026-06-20 $at");
            $this->trouble = fn () => [200, ['data' => $events($reboot, $boot)]];

            return app(CloudResize::class)->progress($machine, 'big', null, $began)->name;
        };

        $this->assertSame('BUSY', $see('12:03:35', null, null));
        $this->assertSame('BUSY', $see('12:03:40', 'scheduled', null));
        $this->assertSame('BUSY', $see('12:03:50', 'finished', 'started'));
        $this->assertSame('DONE', $see('12:04:10', 'finished', 'finished'));
        $this->assertSame('DONE', $see('12:06:00', null, null));
    }

    public function test_a_locked_droplet_is_still_being_changed(): void
    {
        $this->given('digitalocean');
        // The request had no answer, so there is no number to ask for.
        [$this->asked, $this->busy] = [true, 1];
        $progress = fn () => app(CloudResize::class)->progress($this->server->serverInstance, 'big', null, now())->name;
        $this->assertSame('BUSY', $progress());
        $this->busy = 0;
        $this->assertSame('IDLE', $progress());
        $this->size = 'big';
        $this->assertSame('DONE', $progress());
    }

    public function test_a_request_that_never_arrived_ends_after_five_minutes(): void
    {
        $this->given('vultr');
        $this->order();
        $this->trouble = fn (string $what) => str_starts_with($what, 'PATCH') ? [0, []] : null;
        $began = now();
        $upgrade = $this->letItRun();

        $this->assertSame([ServerUpgrade::FAILED, 'The cloud company did not start the change.'], [$upgrade->status, $upgrade->error]);
        $this->assertEqualsWithDelta(5, $began->diffInMinutes($upgrade->finished_at), 1);
        $this->assertSame(['PATCH instances/7'], $this->changes);
    }

    public function test_a_machine_that_does_not_start_again(): void
    {
        $this->given('digitalocean');
        $this->order();
        $this->trouble = fn (string $what) => $this->asked && $what === 'POST droplets/7/actions' ? [422, ['message' => 'No.']] : null;
        $upgrade = $this->letItRun();

        $this->assertSame(ServerUpgrade::FAILED, $upgrade->status);
        $this->assertStringContainsString('did not start again', $upgrade->error);
        $this->assertOldPlan();
        Mail::assertQueued(ServerUpgradeFailed::class, fn (ServerUpgradeFailed $mail) => str_contains($mail->render(), 'please turn it on'));
        Mail::assertQueued(ServerNotUpgraded::class, fn (ServerNotUpgraded $mail) => str_contains($mail->render(), 'may be offline'));
    }

    /** The plan page saves the number. */
    public function test_an_upgrade_at_hetzner_with_the_number_of_the_size(): void
    {
        $this->given('hetzner', ['sold-out' => [8, 9999, 200, 50]]);
        foreach (self::HETZNER as $id => $name) {
            Plan::where('size_slug', $name)->update(['size_slug' => (string) $id]);
        }
        $offered = $this->getJson("/api/servers/{$this->server->id}/upgrade")->assertOk()->json('plans');
        $this->assertEquals([24], array_column($offered, 'monthly'), 'not the one that is sold out');

        $this->order(Plan::where('size_slug', '2')->sole())->assertStatus(202);
        $this->assertSame(ServerUpgrade::FINISHED, $this->letItRun()->status);
        $this->assertSame(['big', true, '2'], [$this->size, $this->on, $this->server->fresh()->plan->size_slug]);
    }

    public function test_a_machine_that_does_not_shut_down_is_left_alone(): void
    {
        $this->given('hetzner');
        $this->order();
        $this->trouble = fn (string $what) => str_ends_with($what, 'shutdown') ? [201, []] : null;
        $upgrade = $this->letItRun();

        $this->assertSame([ServerUpgrade::FAILED, 'The machine did not shut down.'], [$upgrade->status, $upgrade->error]);
        $this->assertSame(['POST servers/7/actions/shutdown'], $this->changes);
    }

    public function test_hours_are_fine_but_not_forever(): void
    {
        $this->given('vultr');
        $this->order();
        $this->busy = 1080;
        $this->assertSame(ServerUpgrade::FINISHED, $this->letItRun()->status, 'three hours');

        $this->given('vultr');
        $this->order();
        $this->busy = 100000;
        $this->assertSame(ServerUpgrade::FAILED, $this->letItRun()->status);
    }

    // ---- Who may, and what it costs ----------------------------------------

    public function test_who_may_not_upgrade(): void
    {
        $this->given('vultr');
        $this->order(price: 20)->assertStatus(409)->assertJsonPath('message', 'The price of this plan has changed. Please look at it again.');
        $this->order(Plan::where('size_slug', 'small')->first())->assertStatus(409);
        $this->postJson("/api/servers/{$this->server->id}/upgrade", [])->assertStatus(422);

        $this->ann->update(['credits' => 23.99]);
        $this->order()->assertStatus(409)->assertJsonPath('message', 'Your credits are too low for this plan. Please add credits first.');
        $this->assertFalse($this->getJson("/api/servers/{$this->server->id}/upgrade")->json('plans.0.enough_credits'));
        $this->ann->update(['credits' => 24]);

        foreach ([['agent_status' => 'installing'], ['agent_status' => '1', 'server_instance_id' => null]] as $state) {
            $machine = $this->server->server_instance_id;
            $this->server->update($state);
            $this->order()->assertStatus(409);
            $this->getJson("/api/servers/{$this->server->id}/upgrade")->assertStatus(409);
            $this->server->update(['agent_status' => '1', 'server_instance_id' => $machine]);
        }

        $reminder = $this->ann->creditReminders()->create(['server_id' => $this->server->id, 'subscription_id' => $this->server->subscription->id, 'started_at' => '2026-06-10', 'due_at' => '2026-06-16', 'end_at' => '2026-06-25']);
        $this->order()->assertStatus(409);
        $reminder->delete();

        Sanctum::actingAs(User::factory()->create(['credits' => 500]));
        $this->order()->assertForbidden();
        $this->getJson("/api/servers/{$this->server->id}/upgrade")->assertForbidden();

        $this->assertSame(0, ServerUpgrade::count());
        $this->assertSame([], $this->changes);
        Sanctum::actingAs($this->ann->fresh());
        $this->order()->assertStatus(202);
    }

    public function test_lightsail_has_no_upgrade(): void
    {
        $this->given('lightsail');
        $this->order()->assertStatus(409)->assertJsonPath('message', 'This server cannot be upgraded.');
        $this->assertFalse($this->getJson("/api/servers/{$this->server->id}")->json('page.can.upgrade'));
    }

    public function test_the_price_is_the_one_agreed_to(): void
    {
        $this->given('vultr');
        $this->order();
        $this->big()->update(['price_per_month' => 99]);
        $this->big()->delete();
        $this->letItRun();
        $this->assertSame(24.0, (float) $this->server->subscription()->value('monthly_price'));
    }

    public function test_the_administrator_cannot_delete_it_in_the_middle(): void
    {
        $this->given('vultr');
        $this->order();
        Sanctum::actingAs(User::where('role', 'administrator')->first());
        $this->deleteJson("/api/admin/servers/{$this->server->id}")->assertStatus(409);
        $this->assertNotSoftDeleted($this->server);
    }

    public function test_it_goes_on_after_the_queue_stopped_and_two_at_once_are_one(): void
    {
        $this->given('vultr');
        $this->order();
        Queue::assertPushed(AdvanceUpgrade::class, 1);
        $this->artisan('servers:continue-upgrades');
        Queue::assertPushed(AdvanceUpgrade::class, 1);

        $upgrades = app(ServerUpgrades::class);
        $upgrades->advance(ServerUpgrade::first());
        $upgrades->advance(ServerUpgrade::first());
        $this->assertSame(['PATCH instances/7'], $this->changes);
        $this->assertSame('resizing', ServerUpgrade::first()->step, 'the second one did not look');

        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('servers:continue-upgrades');
        Queue::assertPushed(AdvanceUpgrade::class, 2);

        $this->server->delete();
        $this->assertSame('The server was deleted.', $this->letItRun()->error);
        Carbon::setTestNow(now()->addMinutes(5));
        $this->artisan('servers:continue-upgrades');
        Queue::assertPushed(AdvanceUpgrade::class, 2);
    }
}
