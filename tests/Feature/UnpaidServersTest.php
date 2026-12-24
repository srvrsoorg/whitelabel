<?php

namespace Tests\Feature;

use App\Enums\RemovalReason;
use App\Http\Utilities\Client;
use App\Jobs\Subscription\CreditReminder;
use App\Mail\Admin\Server\MachineStillRunning;
use App\Mail\Admin\Server\ServerNotDeleted;
use App\Mail\Admin\Ticket\CustomerReplied;
use App\Mail\Admin\Ticket\NotifyTicketCreated;
use App\Mail\User\CreditReminder\ServerDeletionMail;
use App\Models\Admin\BasicDetail;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Server\Server;
use App\Models\Server\ServerInstance;
use App\Models\Server\Subscription;
use App\Models\User;
use App\Services\Server\CloudMachines;
use App\Services\Server\ServerCreation;
use App\Services\Server\ServerRemoval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** An unpaid server is deleted on its last day or the day after, never later, and never when it is paid. */
class UnpaidServersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ann;

    /** @var array<int, string> "METHOD url" */
    private array $asked = [];

    /** What the two answer: [status, body], or null for no connection. */
    private ?array $central = [204, []];

    private ?array $cloud = [204, []];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-06-20 00:01:00');
        config(['app.serveravatar' => 'https://central.test']);
        BasicDetail::create(['key' => 'license_key', 'value' => 'KEY']);
        $this->admin = User::factory()->create(['role' => 'administrator', 'email' => 'admin@example.com']);
        $this->ann = User::factory()->create(['name' => 'Ann', 'email' => 'ann@example.com', 'credits' => -3.2]);
        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $this->asked[] = $request->method().' '.$request->url();
            $answer = str_contains($request->url(), 'central.test') ? $this->central : $this->cloud;

            return $answer === null ? Http::failedConnection() : Http::response($answer[1], $answer[0]);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function server(string $end = '2026-06-20 10:00:00', string $provider = 'vultr', array $machine = []): Server
    {
        $cloud = CloudProvider::firstOrCreate(['provider' => $provider], ['access_key' => 'CLOUDKEY', 'access_secret' => 'x', 'key' => 'x']);
        $plan = DB::table('plans')->insertGetId(['provider_id' => $cloud->id, 'region' => 'x', 'ram' => '1', 'disk' => '1', 'size_slug' => 'x']);
        $instance = ServerInstance::create($machine + ['cloud_provider_id' => $cloud->id, 'instance_id' => '4711', 'name' => 'shop-x1', 'version' => '24', 'key' => 'k', 'region' => 'blr']);
        $server = Server::factory()->create(['user_id' => $this->ann->id, 'provider_name' => $provider, 'server_instance_id' => $instance->id]);
        $subscription = Subscription::create(['user_id' => $this->ann->id, 'server_id' => $server->id, 'plan_id' => $plan, 'monthly_price' => 12]);
        $this->ann->creditReminders()->create(['server_id' => $server->id, 'subscription_id' => $subscription->id, 'started_at' => '2026-06-10', 'due_at' => '2026-06-16', 'end_at' => $end]);

        return $server;
    }

    private function runOn(string $day): void
    {
        Carbon::setTestNow("$day 00:01:00");
        (new CreditReminder($this->ann->fresh()))->handle();
    }

    public function test_on_the_last_day_server_and_machine_are_deleted(): void
    {
        $server = $this->server();
        $this->runOn('2026-06-19');
        $this->assertSame([], $this->asked);

        $this->runOn('2026-06-20');

        $this->assertSoftDeleted($server);
        $this->assertSoftDeleted($server->serverInstance()->withTrashed()->first());
        $this->assertSame('DELETE https://api.vultr.com/v2/instances/4711', end($this->asked));
        Http::assertSent(fn ($request) => ! str_contains($request->url(), 'vultr') || $request->hasHeader('Authorization', 'Bearer CLOUDKEY'));
        Mail::assertQueued(ServerDeletionMail::class, 1);
        Mail::assertNotQueued(MachineStillRunning::class);
    }

    public function test_when_the_cloud_company_refuses_the_administrator_hears_why(): void
    {
        $server = $this->server();
        $this->cloud = [403, ['error' => 'Unauthorized IP address: 192.0.2.1', 'status' => 403]];

        $this->runOn('2026-06-20');

        $this->assertSoftDeleted($server);
        Mail::assertQueued(ServerDeletionMail::class, 1);
        Mail::assertQueued(MachineStillRunning::class, function (MachineStillRunning $mail) {
            $html = $mail->render();

            return $mail->hasTo('admin@example.com') && str_contains($html, 'Unauthorized IP address: 192.0.2.1 (403)')
                && str_contains($html, '4711') && str_contains($html, 'ann@example.com') && str_contains($html, 'Check the balance');
        });
        // Once: the next day has nothing left to do.
        $this->runOn('2026-06-21');
        Mail::assertQueued(MachineStillRunning::class, 1);
    }

    public function test_no_connection_means_one_more_try_on_the_next_day(): void
    {
        $server = $this->server();
        $this->central = null;
        $this->runOn('2026-06-20');
        $this->assertNotSoftDeleted($server);
        $this->assertNotSoftDeleted($server->serverInstance);
        Mail::assertNothingQueued();

        $this->central = [204, []];
        $this->runOn('2026-06-21');
        $this->assertSoftDeleted($server);
        Mail::assertQueued(ServerDeletionMail::class, 1);
        Mail::assertNotQueued(ServerNotDeleted::class);
    }

    public function test_after_two_days_it_stops_and_tells_the_administrator(): void
    {
        $server = $this->server();
        $this->central = null;
        foreach (['2026-06-20', '2026-06-21'] as $day) {
            $this->runOn($day);
        }
        Mail::assertQueued(ServerNotDeleted::class, fn (ServerNotDeleted $mail) => $mail->hasTo('admin@example.com') && str_contains($mail->render(), $server->name));

        [$this->central, $this->asked] = [[204, []], []];
        foreach (['2026-06-22', '2026-06-23', '2026-07-20'] as $day) {
            $this->runOn($day);
        }
        $this->assertSame([], $this->asked);
        $this->assertNotSoftDeleted($server);
        Mail::assertQueued(ServerNotDeleted::class, 1);
        Mail::assertNotQueued(ServerDeletionMail::class);
    }

    public function test_a_customer_who_has_paid_keeps_the_server(): void
    {
        $server = $this->server();
        $this->central = null;
        $this->runOn('2026-06-20');
        $this->central = [204, []];
        $this->asked = [];
        // Paid, but the hourly job has not taken the reminder away yet.
        $this->ann->update(['credits' => 0.5]);

        $this->runOn('2026-06-21');

        $this->assertSame([], $this->asked);
        $this->assertNotSoftDeleted($server);
    }

    public function test_a_payment_in_the_middle_saves_the_servers_that_are_left(): void
    {
        [$first, $second] = [$this->server(), $this->server()];
        $this->mock(ServerRemoval::class)->shouldReceive('remove')->once()->andReturnUsing(function (Server $server, RemovalReason $reason): void {
            $this->assertSame(RemovalReason::UNPAID, $reason);
            $server->delete();
            $this->ann->update(['credits' => 50]);
        });

        $this->runOn('2026-06-20');

        $this->assertSoftDeleted($first);
        $this->assertNotSoftDeleted($second);
    }

    /** @return array<string, array{string, string}> */
    public static function clouds(): array
    {
        return [
            'vultr' => ['vultr', 'https://api.vultr.com/v2/instances/4711'],
            'hetzner' => ['hetzner', 'https://api.hetzner.cloud/v1/servers/4711'],
            'linode' => ['linode', 'https://api.linode.com/v4/linode/instances/4711'],
            'digitalocean' => ['digitalocean', 'https://api.digitalocean.com/v2/droplets/4711'],
        ];
    }

    #[DataProvider('clouds')]
    public function test_every_cloud_company(string $provider, string $url): void
    {
        $machine = $this->server(provider: $provider)->serverInstance;
        $delete = fn () => app(CloudMachines::class)->delete($machine);

        // Deleted; accepted; not there any more.
        foreach ([204, 200, 202, 404] as $status) {
            $this->cloud = [$status, ['message' => 'x']];
            $this->assertNull($delete());
        }
        $this->assertSame(['DELETE '.$url], array_values(array_unique($this->asked)));

        foreach ([['errors' => [['reason' => 'Because.']]], ['error' => ['code' => 'x', 'message' => 'Because.']], ['error' => 'Because.'], ['id' => 'x', 'message' => 'Because.']] as $body) {
            $this->cloud = [401, $body];
            $this->assertSame('Because. (401)', $delete());
        }
        $this->cloud = [500, []];
        $this->assertSame('Error 500', $delete());
        $this->cloud = null;
        $this->assertSame('There was no answer.', $delete());
    }

    /** An address without the number would mean every machine of the account. */
    public function test_nothing_is_asked_without_the_number_of_the_machine(): void
    {
        foreach ([null, '', '../instances', '4711?x=1'] as $number) {
            $machine = $this->server(machine: ['instance_id' => $number])->serverInstance;
            $this->assertSame('The number of the machine is not known.', app(CloudMachines::class)->delete($machine));
        }
        $this->assertSame([], $this->asked);
    }

    public function test_the_same_for_the_delete_button_and_a_failed_creation(): void
    {
        $this->cloud = [500, []];
        $reasons = ['The customer deleted the server' => null, 'An administrator deleted the customer' => null, 'Creating the customer' => null];
        $server = $this->server();
        Sanctum::actingAs($this->ann);
        $this->deleteJson("/api/servers/{$server->id}")->assertOk()->assertJsonMissing(['Error 500']);
        $this->assertSoftDeleted($server);

        $server = $this->server();
        Sanctum::actingAs($this->admin);
        $this->deleteJson("/api/admin/servers/{$server->id}")->assertOk();

        $server = $this->server();
        $server->update(['agent_status' => 'installing']);
        app(ServerCreation::class)->failed($server, 'x');

        $html = Mail::queued(MachineStillRunning::class)->map->render()->implode('');
        Mail::assertQueued(MachineStillRunning::class, 3);
        foreach (array_keys($reasons) as $reason) {
            $this->assertStringContainsString($reason, $html);
        }
        $this->assertStringNotContainsString('Check the balance', $html);
    }

    public function test_a_name_or_ticket_title_cannot_put_a_link_in_the_emails(): void
    {
        $this->ann->update(['name' => '[Click](https://evil.example) | x']);
        $server = $this->server();
        $machine = new MachineStillRunning($this->admin, $this->ann, $server, $server->serverInstance, RemovalReason::UNPAID, '[Click](https://evil.example)');

        $ticket = $this->ann->tickets()->create(['title' => '[Click](https://evil.example)', 'department' => 'support']);
        $reply = $ticket->replies()->create(['reply' => 'x']);

        foreach ([$machine, new ServerNotDeleted($this->admin, $this->ann, $server, 'x'), new NotifyTicketCreated($this->admin, $ticket), new CustomerReplied($this->admin, $reply)] as $mail) {
            $this->assertStringNotContainsString('href="https://evil.example', $mail->render());
            $this->assertStringContainsString('ann@example.com', $mail->render());
        }
    }

    public function test_the_old_way_that_ignored_the_answer_is_gone(): void
    {
        $this->assertFalse(method_exists(Client::class, 'deleteServerInstance'));
    }
}
