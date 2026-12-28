<?php

namespace Tests\Feature;

use App\Jobs\Server\InstanceDetail;
use App\Jobs\Server\InstanceInstall;
use App\Jobs\Server\ServerUpdate;
use App\Mail\Server\ServerCreated;
use App\Mail\Server\ServerCreationFailed;
use App\Models\Admin\BasicDetail;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Admin\Configuration\Plan;
use App\Models\Admin\SiteSetting;
use App\Models\Server\Server;
use App\Models\Server\Subscription;
use App\Models\Ticket;
use App\Models\User;
use App\Rules\ServerNameRule;
use App\Services\Server\InstallSteps;
use App\Services\Server\RemoteInstall;
use App\Services\Server\ServerCreation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Customers' servers through ServerAvatar's API. Two rules above all: a customer reaches only their
 * own servers, though one licence reaches everybody's; and a server is deleted only when a person
 * wants it, or when making it really failed.
 */
class ServersTest extends TestCase
{
    use RefreshDatabase;

    private User $ann;

    private User $bob;

    /** What ServerAvatar was asked, "METHOD path". */
    private array $asked = [];

    /** @var array<string, mixed> "METHOD path" => [status, body] | null for no answer */
    private array $central = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.serveravatar' => 'https://central.test']);
        BasicDetail::create(['key' => 'license_key', 'value' => 'KEY']);
        SiteSetting::create(['sa_org_id' => 12, 'app_name' => 'Hosting', 'tag_line' => 'x', 'color_code' => '159C8C']);
        [$this->ann, $this->bob] = [User::factory()->create(['credits' => 100]), User::factory()->create(['credits' => 100])];
        Mail::fake();
        Queue::fake();
        Http::preventStrayRequests();
        Http::fake(['central.test/*' => function ($request) {
            $path = $request->method().' '.str_replace('https://central.test/api/v1/reseller-panel/', '', strtok($request->url(), '?'));
            $this->asked[] = $path;
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer KEY'));
            $answer = $this->central[$path] ?? [404, ['message' => 'This server is not in your account.', 'code' => 'reseller_panel_server_not_found']];

            return $answer === 'down' ? Http::response('<html>Bad gateway</html>', 502) : Http::response($answer[1], $answer[0]);
        }]);
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    private function serverOf(User $user, array $attributes = []): Server
    {
        return Server::factory()->create($attributes + ['user_id' => $user->id]);
    }

    // ---- Only the own servers ---------------------------------------------

    #[DataProvider('ownRoutes')]
    public function test_a_customer_cannot_touch_another_customers_server(string $method, string $path): void
    {
        $server = $this->serverOf($this->bob);
        $this->as($this->ann)->json($method, "/api/servers/{$server->id}{$path}")->assertForbidden();

        $this->assertSame([], $this->asked, 'ServerAvatar was not even asked');
        $this->assertNotNull($server->fresh());
    }

    public static function ownRoutes(): array
    {
        return ['open' => ['GET', '/panel'], 'details' => ['GET', ''], 'status' => ['PATCH', '/update'], 'reconnect' => ['GET', '/reconnect'], 'delete' => ['DELETE', '']];
    }

    public function test_the_list_holds_only_the_own_servers_and_no_password(): void
    {
        $own = $this->serverOf($this->ann, ['password' => 'root-secret', 'database_password' => 'db-secret', 'redis_password' => 'redis-secret']);
        $this->serverOf($this->bob);

        $response = $this->as($this->ann)->getJson('/api/servers')->assertOk()->assertJsonCount(1, 'servers.data')->assertJsonPath('servers.data.0.id', $own->id);
        $details = $this->getJson("/api/servers/{$own->id}")->assertOk();
        $this->assertStringNotContainsString('secret', $response->getContent().$details->getContent());
    }

    public function test_the_list_counts_all_own_servers_by_state(): void
    {
        foreach (['1', '1', '1', '0', 'installing', 'inspecting', 'failed'] as $state) {
            $this->serverOf($this->ann, ['agent_status' => $state]);
        }
        $this->serverOf($this->ann, ['agent_status' => 'failed'])->delete();
        $this->serverOf($this->bob, ['agent_status' => 'failed']);
        $all = ['connected' => 3, 'disconnected' => 1, 'installing' => 2, 'failed' => 1, 'total' => 7];

        // Whatever the list itself shows: one page, a search, nothing found.
        $this->as($this->ann)->getJson('/api/servers')->assertOk()->assertJsonPath('servers.total', 7)->assertJsonPath('counts', $all);
        $this->getJson('/api/servers?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'servers.data')->assertJsonPath('counts', $all);
        $this->getJson('/api/servers?search=no-such-server')->assertOk()->assertJsonCount(0, 'servers.data')->assertJsonPath('counts', $all);
    }

    public function test_the_list_counts_nothing_for_a_customer_without_servers(): void
    {
        $this->serverOf($this->bob);
        $this->as($this->ann)->getJson('/api/servers')->assertOk()->assertJsonPath('counts', ['connected' => 0, 'disconnected' => 0, 'installing' => 0, 'failed' => 0, 'total' => 0]);
    }

    public function test_a_ticket_names_only_an_own_server(): void
    {
        $ticket = ['title' => 'Help', 'department' => 'x', 'description' => 'x'];
        User::factory()->create(['role' => 'administrator']);
        $this->as($this->ann)->postJson('/api/user/tickets', $ticket + ['server_id' => $this->serverOf($this->bob)->id])->assertUnprocessable()->assertJsonValidationErrors('server_id');
        $this->assertSame(0, Ticket::query()->count());

        $this->postJson('/api/user/tickets', $ticket + ['server_id' => $this->serverOf($this->ann)->id])->assertOk();
    }

    public function test_an_old_servers_number_is_found_by_its_ip_and_never_used_before(): void
    {
        $server = Server::factory()->old(105)->create(['user_id' => $this->ann->id, 'ip' => '203.0.113.10']);
        $this->central = ['GET servers/find' => [200, ['data' => ['id' => 2048]]], 'POST servers/2048/login-link' => [201, ['data' => ['url' => 'https://panel.example.com/x']]]];

        $this->as($this->ann)->getJson("/api/servers/{$server->id}/panel")->assertOk()->assertExactJson(['url' => 'https://panel.example.com/x']);
        $this->assertSame(['GET servers/find', 'POST servers/2048/login-link'], $this->asked);
        $this->assertSame([2048, true], [(int) $server->fresh()->sa_server_id, $server->fresh()->sa_id_updated]);

        $this->asked = [];
        $this->getJson("/api/servers/{$server->id}/panel")->assertOk();
        $this->assertSame(['POST servers/2048/login-link'], $this->asked, 'found once');
    }

    public function test_one_address_on_two_customers_servers_gives_neither_the_server(): void
    {
        $old = Server::factory()->old()->create(['user_id' => $this->ann->id, 'ip' => '203.0.113.10']);
        $this->serverOf($this->bob, ['ip' => '203.0.113.10', 'sa_server_id' => 2048]);
        $this->central = ['GET servers/find' => [200, ['data' => ['id' => 2048]]]];

        $this->as($this->ann)->getJson("/api/servers/{$old->id}/panel")->assertStatus(500)->assertJsonPath('message', 'This server is not connected yet. Please open a support ticket.');
        $this->assertSame([], $this->asked);
    }

    public function test_a_server_another_customer_has_is_never_taken(): void
    {
        $this->serverOf($this->bob, ['ip' => '203.0.113.99', 'sa_server_id' => 2048]);
        $old = Server::factory()->old()->create(['user_id' => $this->ann->id, 'ip' => '203.0.113.10']);
        $this->central = ['GET servers/find' => [200, ['data' => ['id' => 2048]]], 'POST servers/2048/login-link' => [201, ['data' => ['url' => 'https://panel.example.com/bob']]], 'DELETE servers/2048' => [204, []]];

        $this->as($this->ann)->getJson("/api/servers/{$old->id}/panel")->assertStatus(500);
        $this->deleteJson("/api/servers/{$old->id}")->assertStatus(500);
        $this->assertNotContains('POST servers/2048/login-link', $this->asked);
        $this->assertNotContains('DELETE servers/2048', $this->asked);
        $this->assertFalse($old->fresh()->sa_id_updated);
    }

    public function test_a_name_another_customer_uses_is_refused(): void
    {
        $this->serverOf($this->bob, ['name' => 'shop']);
        $this->central = ['GET servers/check' => [200, ['data' => ['available' => true]]]];

        $this->as($this->ann);
        $check = fn (string $name) => Validator::make(['name' => $name], ['name' => new ServerNameRule])->errors()->first();
        $this->assertSame('The name already exists.', $check('shop'));
        $this->assertSame('', $check('blog'));
        $this->central = ['GET servers/check' => 'down'];
        $this->assertStringContainsString('could not be reached', $check('blog'));
    }

    public function test_a_customer_reads_nothing_about_the_resellers_plan_or_serveravatar(): void
    {
        $server = $this->serverOf($this->ann, ['sa_server_id' => 3000]);
        foreach ([[403, ['message' => 'The Reseller Panel is not active on this account. The owner needs the Business plan.', 'code' => 'reseller_panel_inactive']], 'down'] as $answer) {
            $this->central = ['POST servers/3000/login-link' => $answer, 'GET organizations' => $answer];
            $message = $this->as($this->ann)->getJson("/api/servers/{$server->id}/panel")->assertStatus(500)->json('message');
            $this->assertDoesNotMatchRegularExpression('/ServerAvatar|Business|Reseller/', $message);
            $admin = $this->as(User::factory()->create(['role' => 'administrator']))->getJson('/api/admin/get-organizations')->assertStatus(500)->json('message');
            $this->assertMatchesRegularExpression('/ServerAvatar|Business/', $admin);
        }
    }

    // ---- Making a server ---------------------------------------------------

    private function newServer(array $attributes = []): Server
    {
        $provider = DB::table('cloud_providers')->insertGetId(['provider' => 'none', 'access_key' => 'x', 'key' => 'k', 'created_at' => now(), 'updated_at' => now()]);
        $instance = DB::table('server_instances')->insertGetId(['cloud_provider_id' => $provider, 'instance_id' => '77', 'name' => 'i', 'version' => '24', 'key' => 'k', 'region' => 'r', 'created_at' => now(), 'updated_at' => now()]);
        $plan = DB::table('plans')->insertGetId(['provider_id' => $provider, 'ram' => '1', 'disk' => '1', 'size_slug' => 's', 'region' => 'r', 'price_per_month' => 20, 'created_at' => now(), 'updated_at' => now()]);
        $server = $this->serverOf($this->ann, $attributes + ['agent_status' => 'installing', 'sa_server_id' => 3000, 'plan_id' => $plan, 'cloud_provider_id' => $provider, 'server_instance_id' => $instance]);
        $server->metas()->create(['name' => 'monthly_price', 'value' => '9.50']);

        return $server;
    }

    public function test_a_ready_server_is_charged_and_announced_once(): void
    {
        $server = $this->newServer();
        $late = $server->fresh();
        $this->central = ['GET servers/3000' => [200, ['data' => ['status' => 'installing', 'installation' => ['step' => 5, 'total' => 10, 'title' => 'Installing PHP']]]]];
        $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.label', 'Installing PHP')->assertJsonPath('response.configurationInPercentage', 50)->assertJsonPath('response.status', 'installing');
        $this->assertSame(0, Subscription::query()->count(), 'nothing is charged while it installs');

        $this->central = ['GET servers/3000' => [200, ['data' => ['status' => 'ready', 'os' => 'Ubuntu 24.04', 'hostname' => 'h']]]];
        $this->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'completed');
        // The queue's check, begun before the page's answer.
        (new ServerUpdate($late))->handle(app(ServerCreation::class));
        $this->asked = [];
        $this->patchJson("/api/servers/{$server->id}/update")->assertOk();
        $this->assertSame([], $this->asked, 'a ready server is not asked about again');

        $this->assertSame('9.50', number_format((float) Subscription::query()->sole()->monthly_price, 2));
        Mail::assertQueued(ServerCreated::class, 1);
        $this->assertSame(['1', 'Ubuntu 24.04'], [$server->fresh()->agent_status, $server->fresh()->operating_system]);
        Mail::assertQueued(ServerCreated::class, fn (ServerCreated $mail) => ! str_contains($mail->render(), 'Password'));
    }

    public function test_the_installation_page_lists_what_is_done_and_what_comes(): void
    {
        $server = $this->newServer(['sa_id_updated' => false]);
        $steps = function (array $headers = []) use ($server) {
            $answer = $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update", [], $headers)->assertOk()->json('response');

            return [array_column($answer['steps'], 'status'), array_column($answer['steps'], 'title'), $answer];
        };
        $list = fn (int $done, string $now) => array_merge(array_fill(0, $done, 'done'), [$now], array_fill(0, 9 - $done, 'waiting'));

        [$status, $titles, $answer] = $steps();
        $this->assertSame($list(0, 'running'), $status);
        $this->assertSame(['Creating the machine', 'Connecting to the machine', 'Checking the server'], array_slice($titles, 0, 3));
        $this->assertSame($server->created_at, now()->parse($answer['started_at'])->format('Y-m-d H:i:s'));

        app(InstallSteps::class)->reached($server, InstallSteps::CONNECT);
        $this->assertSame($list(1, 'running'), $steps()[0]);

        $server->forceFill(['sa_id_updated' => true])->save();
        $server->metas()->create(['name' => 'install_command', 'value' => 'x']);
        $this->mock(RemoteInstall::class)->shouldReceive('start')->once();
        app()->call([new InstanceInstall($server->fresh()), 'handle']);
        $this->central = ['GET servers/3000' => 'down'];
        $this->assertSame($list(2, 'running'), $steps()[0], 'the installer runs, nothing is heard yet');

        $at = fn (int $part, int $total = 8) => $this->central = ['GET servers/3000' => [200, ['data' => ['status' => 'installing', 'installation' => ['step' => $part, 'total' => $total, 'title' => 'Setting up services']]]]];
        $at(5);
        $this->assertSame($list(6, 'running'), $steps()[0]);
        $this->assertSame(json_decode(file_get_contents(lang_path('de.json')), true)['Setting up services'], $steps(['X-Language' => 'de'])[1][6]);
        // A late report, no answer, and an installer that counts in another way: nothing goes back.
        foreach ([fn () => $at(3), fn () => $this->central = ['GET servers/3000' => 'down'], fn () => $at(14, 22)] as $change) {
            $change();
            $this->assertSame($list(6, 'running'), $steps()[0]);
        }

        $this->central = ['GET servers/3000' => [200, ['data' => ['status' => 'failed', 'failure_message' => 'The disk is full.']]], 'DELETE servers/3000' => [204, []]];
        $this->assertSame($list(6, 'failed'), $steps()[0], 'it says where it stopped');

        $ready = $this->newServer(['name' => 'second', 'sa_server_id' => 3001, 'server_instance_id' => null]);
        app(InstallSteps::class)->reached($ready, 9);
        $this->central = ['GET servers/3001' => [200, ['data' => ['status' => 'ready']]]];
        $this->patchJson("/api/servers/{$ready->id}/update")->assertOk()->assertJsonPath('response.status', 'completed')->assertJsonPath('response.steps.9.status', 'done');
        $this->assertFalse($ready->metas()->where('name', InstallSteps::META)->exists());
    }

    public function test_an_installation_that_never_starts_ends(): void
    {
        $server = $this->newServer();
        $waiting = ['GET servers/3000' => [200, ['data' => ['status' => 'pending', 'installation' => ['step' => null, 'total' => null, 'title' => null]]]], 'DELETE servers/3000' => [204, []]];
        $status = fn () => $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->json('response.status');

        $this->central = $waiting;
        $this->travel(44)->minutes();
        $this->assertSame('installing', $status());
        $this->travel(2)->minutes();
        $this->central = ['GET servers/3000' => 'down'];
        $this->assertSame('installing', $status(), 'no answer says nothing about the server');
        $this->central = ['GET servers/3000' => [200, ['data' => ['status' => 'installing', 'installation' => ['step' => 1, 'total' => 8, 'title' => 'x']]]]];
        $this->assertSame('installing', $status(), 'a slow one goes on');

        $this->central = $waiting;
        $this->assertSame('failed', $status());
        $this->assertSame(0, DB::table('server_instances')->whereNull('deleted_at')->count());
        $this->assertSame(0, Subscription::query()->count());
        Mail::assertQueued(ServerCreationFailed::class, 1);
    }

    private function assertGaveUp(Server $server): void
    {
        $this->assertSame('failed', $server->fresh()->agent_status);
        $this->assertSame('The installation did not start on the new server. Please try again.', $server->metas()->where('name', 'error_message')->value('value'));
        $this->assertNotNull(DB::table('server_instances')->where('id', $server->getOriginal('server_instance_id'))->value('deleted_at'), 'the machine is given back');
        $this->assertSame(0, Subscription::query()->where('server_id', $server->id)->count());
        Mail::assertQueued(ServerCreationFailed::class, 1);
    }

    public function test_a_crashed_job_fails_the_server_once(): void
    {
        $server = $this->newServer(['agent_status' => 'inspecting', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $job = new InstanceDetail($server);
        $job->failed(new RuntimeException('killed'));
        $job->failed(null);
        $this->artisan('servers:settle-creations')->assertSuccessful();

        $this->assertGaveUp($server);
        // The lost job comes back: nothing is made.
        app()->call([$job, 'handle']);
        $this->assertSame([], $this->asked);
        Queue::assertNotPushed(InstanceInstall::class);
    }

    public function test_a_crashed_job_leaves_a_server_alone_that_is_in_serveravatar_ready_or_deleted(): void
    {
        $linked = $this->newServer();
        $ready = $this->newServer(['name' => 'ready', 'agent_status' => '1', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $deleted = $this->newServer(['name' => 'gone', 'sa_id_updated' => false]);
        $job = new InstanceDetail($deleted);
        $deleted->fresh()->forceDelete();
        foreach ([new InstanceDetail($linked), new InstanceDetail($ready), $job] as $each) {
            $each->failed(null);
        }

        $this->assertSame(['installing', '1'], [$linked->fresh()->agent_status, $ready->fresh()->agent_status]);
        $this->assertSame(3, DB::table('server_instances')->whereNull('deleted_at')->count());
        $this->assertSame([], $this->asked);
        Mail::assertNothingQueued();
    }

    public function test_a_lost_job_is_noticed_without_an_open_page(): void
    {
        $server = $this->newServer(['agent_status' => 'inspecting', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $this->travel(44)->minutes();
        $this->artisan('servers:settle-creations');
        $this->assertSame('inspecting', $server->fresh()->agent_status, 'a slow one goes on');

        $this->travel(2)->minutes();
        $this->artisan('servers:settle-creations');
        $this->artisan('servers:settle-creations');
        $this->assertGaveUp($server);
    }

    public function test_the_page_notices_a_lost_job_too(): void
    {
        $server = $this->newServer(['agent_status' => 'inspecting', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $this->travel(46)->minutes();
        $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'failed')
            ->assertJsonPath('response.label', 'The installation did not start on the new server. Please try again.');
        $this->assertGaveUp($server);
    }

    public function test_the_check_settles_every_server_by_its_own_state(): void
    {
        [$down, $slow, $ready] = [$this->newServer(['name' => 'a']), $this->newServer(['name' => 'b', 'sa_server_id' => 3001]), $this->newServer(['name' => 'c', 'sa_server_id' => 3002])];
        $this->central = [
            'GET servers/3000' => 'down',
            'GET servers/3001' => [200, ['data' => ['status' => 'installing', 'installation' => ['step' => 2, 'total' => 8, 'title' => 'x']]]],
            'GET servers/3002' => [200, ['data' => ['status' => 'ready']]],
        ];
        $this->travel(46)->minutes();
        $this->artisan('servers:settle-creations')->assertSuccessful();
        $this->artisan('servers:settle-creations');

        $this->assertSame(['installing', 'installing', '1'], [$down->fresh()->agent_status, $slow->fresh()->agent_status, $ready->fresh()->agent_status]);
        $this->assertSame($ready->id, (int) Subscription::query()->sole()->server_id, 'the ready one is charged, once');
        $this->assertSame(3, DB::table('server_instances')->whereNull('deleted_at')->count());
        Mail::assertQueued(ServerCreated::class, 1);
        Mail::assertNotQueued(ServerCreationFailed::class);
    }

    public function test_an_old_server_is_never_given_back(): void
    {
        $server = $this->newServer(['agent_status' => 'inspecting', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $finished = $this->newServer(['name' => 'z', 'agent_status' => '0', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $this->travel(2)->hours();
        $server->forceFill(['created_at' => now()->subDays(3)->subMinute()])->save();
        $this->artisan('servers:settle-creations');
        $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'installing');

        $this->assertSame(['inspecting', '0'], [$server->fresh()->agent_status, $finished->fresh()->agent_status]);
        $this->assertSame(2, DB::table('server_instances')->whereNull('deleted_at')->count());
        Mail::assertNothingQueued();
    }

    public function test_the_stacks_that_can_be_chosen(): void
    {
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'USD', 'currency_symbol' => '$']);
        foreach (['nginx' => true, 'apache2' => true, 'openlitespeed' => true, 'mern' => true, 'docker' => true, 'lemp' => false, 'iis' => false] as $stack => $isAllowed) {
            $errors = $this->as($this->ann)->postJson('/api/servers', ['web_server' => $stack])->assertStatus(422)->json('errors');
            $this->assertSame($isAllowed, ! isset($errors['web_server']), $stack);
        }
    }

    public function test_no_answer_deletes_nothing_while_a_server_is_made(): void
    {
        $server = $this->newServer();
        $this->central = ['GET servers/3000' => 'down'];

        $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'installing');
        (new ServerUpdate($server))->handle(app(ServerCreation::class));

        $this->assertSame('installing', $server->fresh()->agent_status);
        $this->assertSame(1, DB::table('server_instances')->whereNull('deleted_at')->count(), 'the machine is still there');
        Queue::assertPushed(ServerUpdate::class, 1);
    }

    public function test_a_failed_creation_gives_the_machine_back_and_says_why(): void
    {
        $server = $this->newServer();
        $this->central = ['GET servers/3000' => [200, ['data' => ['status' => 'failed', 'failure_message' => 'The disk is full.']]], 'DELETE servers/3000' => [204, []]];

        $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'failed')->assertJsonPath('response.label', 'The disk is full.');
        $this->assertSame(1, count(array_keys($this->asked, 'DELETE servers/3000')));
        $this->assertSame(0, DB::table('server_instances')->whereNull('deleted_at')->count());
        $this->assertSame(0, Subscription::query()->count());
        $this->assertSame('failed', $server->fresh()->agent_status);
        Mail::assertQueued(ServerCreationFailed::class, function (ServerCreationFailed $mail) use ($server) {
            $html = $mail->render();

            return $mail->hasTo($this->ann->email) && $mail->hasSubject("Your server \"{$server->name}\" could not be created")
                && str_contains($html, 'The disk is full.') && str_contains($html, 'You were not charged');
        });
        // The page and the queue ask again: no second email.
        app(ServerCreation::class)->failed(Server::find($server->id), 'x');
        Mail::assertQueued(ServerCreationFailed::class, 1);
    }

    public function test_a_server_that_is_gone_in_serveravatar_does_not_wait_for_ever(): void
    {
        $server = $this->newServer();
        $this->central = ['GET servers/3000' => 'down'];
        (new ServerUpdate($server))->handle(app(ServerCreation::class));
        $this->assertSame('installing', $server->fresh()->agent_status, 'no answer says nothing about the server');

        // Every other path answers "not in your account" here, the removal too.
        $this->central = [];
        $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'failed')->assertJsonPath('response.label', 'The installation failed.');
        $this->assertSame(['failed', null], [$server->fresh()->agent_status, $server->fresh()->sa_server_id]);
        Mail::assertQueued(ServerCreationFailed::class, 1);
    }

    public function test_a_ready_server_never_fails_whatever_serveravatar_says(): void
    {
        foreach (['1', '0'] as $status) {
            $server = $this->newServer(['agent_status' => $status, 'sa_server_id' => 3000 + (int) $status, 'name' => 's'.$status]);
            foreach ([[200, ['data' => ['status' => 'failed']]], 'down', [404, ['message' => 'x', 'code' => 'reseller_panel_server_not_found']]] as $answer) {
                $this->central = ["GET servers/{$server->sa_server_id}" => $answer];
                $this->as($this->ann)->patchJson("/api/servers/{$server->id}/update")->assertOk()->assertJsonPath('response.status', 'completed');
                (new ServerUpdate($server->fresh()))->handle(app(ServerCreation::class));
                app(ServerCreation::class)->failed($server->fresh(), 'x');
            }
            $this->assertSame($status, $server->fresh()->agent_status);
        }
        $this->assertSame(2, DB::table('server_instances')->whereNull('deleted_at')->count());
        $this->assertSame([], preg_grep('/DELETE/', $this->asked));
    }

    public function test_the_install_command_is_started_once(): void
    {
        $server = $this->newServer();
        $server->metas()->create(['name' => 'install_command', 'value' => "curl -fsSL 'https://x' | sudo bash"]);
        $remote = $this->mock(RemoteInstall::class);
        $remote->shouldReceive('start')->once()->ordered()->andThrow(new RuntimeException('refused'));
        $remote->shouldReceive('start')->once()->ordered()->withArgs(fn (Server $s, string $command) => $s->is($server) && $command === "curl -fsSL 'https://x' | sudo bash");

        try {
            app()->call([new InstanceInstall($server), 'handle']);
            $this->fail('no login yet: the queue tries again');
        } catch (RuntimeException) {
            $this->assertSame('installing', $server->fresh()->agent_status);
        }
        app()->call([new InstanceInstall($server), 'handle']);
        app()->call([new InstanceInstall($server), 'handle']);
        Queue::assertPushed(ServerUpdate::class, 1);
    }

    public function test_every_web_server_has_its_stack(): void
    {
        $this->assertSame(['nginx' => 'lemp', 'apache2' => 'lamp', 'openlitespeed' => 'ols', 'mern' => 'mern', 'docker' => 'docker'], InstanceDetail::STACKS);
    }

    // ---- Deleting ----------------------------------------------------------

    public function test_deleting_asks_serveravatar_first_with_the_ip(): void
    {
        $server = $this->newServer(['agent_status' => '1', 'ip' => '203.0.113.7']);
        $this->central = ['DELETE servers/3000' => [204, []]];

        $this->as($this->ann)->deleteJson("/api/servers/{$server->id}")->assertOk();
        Http::assertSent(fn ($request) => $request->method() === 'DELETE' && ($request['ip'] ?? null) === '203.0.113.7');
        $this->assertSoftDeleted('servers', ['id' => $server->id]);
        $this->assertSame(0, DB::table('server_instances')->whereNull('deleted_at')->count());
    }

    #[DataProvider('notDeleted')]
    public function test_nothing_is_deleted_when_serveravatar_does_not_confirm(mixed $answer): void
    {
        $server = $this->newServer(['agent_status' => '1']);
        $this->central = ['DELETE servers/3000' => $answer];

        $this->as($this->ann)->deleteJson("/api/servers/{$server->id}")->assertStatus(500);
        $this->as(User::factory()->create(['role' => 'administrator']))->deleteJson("/api/admin/servers/{$server->id}")->assertStatus(500);
        $this->assertNotNull($server->fresh());
        $this->assertSame(1, DB::table('server_instances')->whereNull('deleted_at')->count());
    }

    public static function notDeleted(): array
    {
        return ['no answer' => ['down'], 'an error' => [[500, ['message' => 'Server Error']]], 'other IP' => [[409, ['message' => 'The IP address does not match.', 'code' => 'reseller_panel_server_ip_mismatch']]]];
    }

    public function test_a_server_gone_from_serveravatar_can_be_removed(): void
    {
        $server = $this->newServer(['agent_status' => '1']);
        $this->as($this->ann)->deleteJson("/api/servers/{$server->id}")->assertOk();
        $this->assertSoftDeleted('servers', ['id' => $server->id]);
    }

    public function test_a_failed_server_serveravatar_never_had_can_be_removed(): void
    {
        $server = $this->newServer(['agent_status' => 'failed', 'sa_server_id' => null, 'sa_id_updated' => false]);
        $this->as($this->ann)->deleteJson("/api/servers/{$server->id}")->assertOk();
        $this->assertNotContains('GET servers/find', $this->asked);
    }

    public function test_reconnect_believes_only_the_server(): void
    {
        $server = $this->serverOf($this->ann, ['agent_status' => '0', 'sa_server_id' => 3000]);
        $this->central = ['POST servers/3000/status-check' => [200, ['data' => [], 'meta' => ['reachable' => false]]]];
        $this->as($this->ann)->getJson("/api/servers/{$server->id}/reconnect")->assertStatus(500);
        $this->assertSame('0', $server->fresh()->agent_status);

        $this->central = ['POST servers/3000/status-check' => [200, ['data' => [], 'meta' => ['reachable' => true]]]];
        $this->getJson("/api/servers/{$server->id}/reconnect")->assertOk();
        $this->assertSame('1', $server->fresh()->agent_status);
    }

    public function test_the_administrator_sees_the_organizations(): void
    {
        $this->central = ['GET organizations' => [200, ['data' => [['id' => 12, 'name' => 'Acme']]]]];
        $this->as($this->ann)->getJson('/api/admin/get-organizations')->assertStatus(403);
        $this->as(User::factory()->create(['role' => 'administrator']))->getJson('/api/admin/get-organizations')->assertOk()->assertExactJson(['organizations' => [['id' => 12, 'name' => 'Acme']]]);
    }

    public function test_the_list_shows_what_the_customer_pays(): void
    {
        $provider = CloudProvider::create(['provider' => 'vultr', 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x']);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $provider->id, 'region' => 'x', 'ram' => '1', 'disk' => '1', 'size_slug' => 'x', 'price_per_month' => 12])->save();
        $make = function (string $name, string $status, ?float $price) use ($plan): void {
            $server = $this->serverOf($this->ann, ['name' => $name, 'agent_status' => $status, 'plan_id' => $plan->id]);
            if ($price !== null) {
                Subscription::create(['user_id' => $this->ann->id, 'server_id' => $server->id, 'plan_id' => $plan->id, 'monthly_price' => $price]);
            }
        };
        $make('ready', '1', 12);
        $make('offline', '0', 9.5);
        $make('free', '1', 0);
        $make('installing', 'installing', null);
        $make('failed', 'failed', null);
        // The reseller raises the plan's price: running servers keep theirs.
        $plan->forceFill(['price_per_month' => 20])->save();

        $prices = array_column($this->as($this->ann)->getJson('/api/servers?per_page=10')->assertOk()->json('servers.data'), 'monthly_price', 'name');

        ksort($prices);
        $this->assertEquals(['failed' => null, 'free' => 0, 'installing' => null, 'offline' => 9.5, 'ready' => 12], $prices);
        $this->assertNull($prices['installing']);
        $this->assertNull($prices['failed']);
    }

    public function test_the_machine_is_called_as_the_server(): void
    {
        $this->assertSame("sudo -n hostnamectl set-hostname my-shop.de && printf '127.0.1.1 %s\\n' my-shop.de | sudo -n tee -a /etc/hosts >/dev/null; install", RemoteInstall::withName('My-Shop.de', 'install'));
        foreach (['a; rm -rf /' => 'a-rm-rf', "x\n\$(id)`id`'\"" => 'x-id-id', '-.-a-.' => 'a'] as $name => $safe) {
            $this->assertStringStartsWith("sudo -n hostnamectl set-hostname {$safe} && ", RemoteInstall::withName($name, 'install'));
        }
        $this->assertSame('install', RemoteInstall::withName('-', 'install'));
        $this->assertStringContainsString(' '.str_repeat('a', 63).' &&', RemoteInstall::withName(str_repeat('a', 80), 'install'));
    }

    public function test_what_nobody_knows_here_is_not_shown(): void
    {
        $server = $this->serverOf($this->ann, ['database_type' => 'mysql']);
        $answers = $this->as($this->ann)->getJson("/api/servers/{$server->id}")->assertOk()->getContent();
        $this->as(User::factory()->create(['role' => 'administrator']));
        $answers .= $this->getJson("/api/admin/servers/{$server->id}")->assertOk()->getContent().$this->getJson('/api/admin/servers')->assertOk()->getContent();
        foreach (['php_cli_version', 'database_type', 'ssh_port'] as $field) {
            $this->assertStringNotContainsString($field, $answers);
        }
    }

    public function test_too_few_credits_name_the_exact_amount_in_the_panels_currency(): void
    {
        config(['currency.default' => 'EUR', 'currency.locale' => 'en-US']);
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'EUR', 'currency_symbol' => '€']);
        $provider = CloudProvider::create(['provider' => 'vultr', 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x', 'visible' => true]);
        $plan = new Plan;
        $plan->forceFill(['provider_id' => $provider->id, 'region' => 'blr', 'ram' => '2048', 'disk' => '1', 'size_slug' => 's', 'price_per_month' => 12, 'visible' => true])->save();
        $this->central = ['GET servers/check' => [200, ['data' => ['available' => true]]]];
        foreach (['11.689' => '€0.32', '2' => '€10.00'] as $credits => $missing) {
            $this->ann->forceFill(['credits' => $credits, 'email_verified_at' => now()])->save();
            $answer = $this->as($this->ann->fresh())->postJson('/api/servers', ['provider' => 'vultr', 'version' => '24', 'name' => 'blog', 'web_server' => 'nginx', 'region' => 'blr', 'sizeSlug' => 's', 'price' => 12]);
            $this->assertSame("You need {$missing} more credits for this plan.", $answer->json('message'));
        }
    }

    public function test_only_ubuntu_versions_the_company_has_can_be_chosen(): void
    {
        BillingDetail::create(['billing_mode' => 'prepaid', 'currency' => 'USD', 'currency_symbol' => '$']);
        foreach (['lightsail', 'vultr', 'hetzner'] as $company) {
            $cloud = CloudProvider::create(['provider' => $company, 'access_key' => 'x', 'access_secret' => 'x', 'key' => 'x', 'visible' => true]);
            // The one at Hetzner is too small, so nothing is sold there.
            (new Plan)->forceFill(['provider_id' => $cloud->id, 'region' => 'blr', 'ram' => $company === 'hetzner' ? '1024' : '2048', 'disk' => '1', 'size_slug' => 's', 'price_per_month' => 12, 'visible' => true])->save();
        }
        $this->central = ['GET servers/check' => [200, ['data' => ['available' => true]]]];
        $this->ann->forceFill(['email_verified_at' => now()])->save();

        $shown = $this->as($this->ann->fresh())->getJson('/api/cloud-providers')->assertOk()->json('cloud_providers');
        $this->assertSame(['lightsail' => ['22', '24'], 'vultr' => ['22', '24', '26']], array_column($shown, 'ubuntu_versions', 'provider'));

        $this->postJson('/api/servers', ['provider' => 'lightsail', 'version' => '26', 'name' => 'blog', 'web_server' => 'nginx', 'region' => 'blr', 'availabilityZone' => 'a', 'sizeSlug' => 's', 'price' => 12])
            ->assertStatus(500)->assertJsonPath('message', 'Ubuntu 26.04 is not available at this cloud provider. Please choose another version.');
        $this->assertSame(0, Server::query()->count());
    }
}
