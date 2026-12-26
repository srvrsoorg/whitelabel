<?php

namespace App\Services\Server;

use App\Enums\RemovalReason;
use App\Mail\Server\ServerCreated;
use App\Mail\Server\ServerCreationFailed;
use App\Models\Server\Server;
use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * What a new server becomes: ready (and charged from then on) or failed. Only a server still being
 * made can fail, and only when its creation failed: a ready one is never touched here, and neither
 * is one ServerAvatar could not be asked about.
 */
class ServerCreation
{
    /** The installer reports its first step in the first minutes. After so many without one it never ran. */
    private const STARTS = 45;

    /** Days a server is looked after while it is made. An older one is nobody's creation any more: its machine is never deleted here. */
    private const FOLLOWED = 3;

    private const NEVER_STARTED = 'The installation did not start on the new server. Please try again.';

    public function __construct(private readonly CentralApi $api, private readonly CentralServers $central, private readonly InstallSteps $steps) {}

    /** Connected ('1') or once connected ('0'); everything else is a server being made, or failed. */
    public static function isFinished(Server $server): bool
    {
        return in_array((string) $server->agent_status, ['1', '0'], true);
    }

    public static function hasFailed(Server $server): bool
    {
        return $server->agent_status === 'failed';
    }

    /** Servers that should be ready or failed by now. Their job may be lost, so nobody would settle them. */
    public static function overdue(): Builder
    {
        return Server::query()->whereNotIn('agent_status', ['1', '0', 'failed'])
            ->whereBetween('created_at', [now()->subDays(self::FOLLOWED), now()->subMinutes(self::STARTS)]);
    }

    /** The job that makes the server ended for good. One ServerAvatar already has is settled by its own state. */
    public function jobEnded(Server $server): void
    {
        $fresh = $server->fresh();
        if ($fresh !== null && ! $fresh->sa_id_updated) {
            $this->failed($fresh, self::NEVER_STARTED);
        }
    }

    /**
     * Asks ServerAvatar how far the server is and settles it when it is done.
     *
     * @return array{label: string, percentage: int}
     *
     * @throws CentralException it could not be asked: nothing changed
     */
    public function refresh(Server $server): array
    {
        if (self::isFinished($server)) {
            return ['label' => 'Ready', 'percentage' => 100];
        }
        if (! $server->sa_id_updated && self::overdue()->whereKey($server->id)->exists()) {
            $this->failed($server, self::NEVER_STARTED);

            return ['label' => 'Failed', 'percentage' => 100];
        }
        if (self::hasFailed($server) || ! $server->sa_id_updated) {
            return ['label' => 'Creating Server', 'percentage' => 3];
        }

        try {
            $state = $this->api->server($this->central->idOf($server));
        } catch (CentralException $e) {
            if (! $e->isNotFound()) {
                throw $e;
            }
            // It was there and is gone: removed after its installation stopped, or by hand.
            $state = ['status' => 'failed'];
        }
        if (($state['status'] ?? null) === 'ready') {
            $this->ready($server, $state);

            return ['label' => 'Ready', 'percentage' => 100];
        }
        if (($state['status'] ?? null) === 'failed') {
            $this->failed($server, $state['failure_message'] ?? 'The installation failed.');

            return ['label' => 'Failed', 'percentage' => 100];
        }

        $step = (int) ($state['installation']['step'] ?? 0);
        if ($step === 0 && now()->parse($server->getRawOriginal('created_at'))->lte(now()->subMinutes(self::STARTS))) {
            $this->failed($server, self::NEVER_STARTED);

            return ['label' => 'Failed', 'percentage' => 100];
        }
        $total = (int) ($state['installation']['total'] ?? 0);
        $this->steps->reported($server, $step, $total);

        return [
            'label' => $state['installation']['title'] ?? $state['status_label'] ?? 'Creating Server',
            'percentage' => $total > 0 ? min(99, max(5, (int) round($step / $total * 100))) : 5,
        ];
    }

    /** @param  array<string, mixed>  $state  ServerAvatar's server */
    private function ready(Server $server, array $state): void
    {
        DB::transaction(function () use ($server, $state): void {
            $fresh = Server::query()->lockForUpdate()->find($server->id);
            // The page and the job may both see it ready: it is charged and announced once.
            if ($fresh === null || self::isFinished($fresh)) {
                return;
            }

            $fresh->update([
                'agent_status' => '1',
                'ssh_status' => '1',
                'operating_system' => $state['os'] ?? $fresh->operating_system,
                'hostname' => $state['hostname'] ?? $fresh->hostname,
                'timezone' => $state['timezone'] ?? $fresh->timezone,
                'country_code' => $state['country_code'] ?? $fresh->country_code,
            ]);

            if ($fresh->plan_id === null) {
                // Its plan was removed for good meanwhile: the customer keeps the server, the administrator is told.
                report(new RuntimeException("Server {$fresh->id} is ready without a plan, so it is not charged."));
            } elseif (! $fresh->subscription()->exists()) {
                $price = $fresh->metas()->where('name', 'monthly_price')->value('value') ?? $fresh->plan?->price_per_month;
                $fresh->subscription()->create([
                    'user_id' => $fresh->user_id,
                    'plan_id' => $fresh->plan_id,
                    'amount' => $price,
                    'monthly_price' => $price,
                ]);
            }
            $fresh->metas()->firstOrCreate(['name' => 'server_creation_mail_sent'], ['value' => true]);
            $fresh->metas()->whereIn('name', ['install_command', 'monthly_price', InstallSteps::META])->delete();
            DB::afterCommit(function () use ($fresh): void {
                ActivityLog::system($fresh->user, 'Server', 'Create', LogLine::of('Server :server is ready.', ['server' => ActivityLog::server($fresh)]));
                Mail::to($fresh->user)->queue((new ServerCreated($fresh))->onQueue('server'));
            });
        });
        $server->refresh();
    }

    /**
     * Gives back what was made: the machine at the provider and the unfinished server in ServerAvatar.
     * The server stays in the customer's list, with the reason, until they remove it.
     */
    public function failed(Server $server, string $reason): void
    {
        $server->refresh();
        $isFirst = DB::transaction(function () use ($server): bool {
            // The status page and the queue may both come here at once: one of them does it.
            $fresh = Server::query()->lockForUpdate()->find($server->id);
            if ($fresh === null || self::isFinished($fresh) || self::hasFailed($fresh)) {
                return false;
            }

            return $fresh->update(['agent_status' => 'failed', 'ssh_status' => 'failed']);
        });
        $server->refresh();
        if (! $isFirst) {
            return;
        }
        $server->metas()->updateOrCreate(['name' => 'error_message'], ['value' => $reason]);
        $server->metas()->where('name', 'install_command')->delete();
        if ($server->user) {
            ActivityLog::system($server->user, 'Server', 'Create', LogLine::of('Server :server could not be created.', ['server' => $server->name]));
            rescue(fn () => Mail::to($server->user)->queue((new ServerCreationFailed($server, $reason))->onQueue('server')));
        }

        app(ServerRemoval::class)->removeMachine($server, RemovalReason::CREATION_FAILED);
        if ($server->sa_id_updated && $server->sa_server_id) {
            try {
                $this->api->deleteServer((int) $server->sa_server_id, $server->ip);
                $server->forceFill(['sa_server_id' => null, 'sa_id_updated' => false])->save();
            } catch (CentralException $e) {
                if ($e->isNotFound()) {
                    $server->forceFill(['sa_server_id' => null, 'sa_id_updated' => false])->save();

                    return;
                }
                // Kept: removing the server from the list tries again.
                report($e);
            }
        }
    }
}
