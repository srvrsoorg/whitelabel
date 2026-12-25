<?php

namespace App\Services\Server;

use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;

/** What the customer sees on the page of a server, besides its own row. */
class ServerPage
{
    public function __construct(private readonly ServerRestart $restart, private readonly ServerUpgrades $upgrades) {}

    /** @return array<string, mixed> */
    public function of(Server $server): array
    {
        // Also one the reseller no longer sells: this server still has it.
        $plan = $server->plan()->withTrashed()->first();
        $subscription = $server->subscription;
        $usage = $subscription?->usageSummaries()->toBase()->selectRaw('sum(deduct_amount) as amount, min(created_at) as since, max(last_deduct_at) as until')->first();
        $since = $usage?->since ? now()->parse($usage->since) : null;

        $upgrade = ServerUpgrade::query()->where('server_id', $server->id)->latest('id')->first();
        $isUpgrading = $upgrade?->isRunning() ?? false;

        return [
            'status' => match (true) {
                ServerCreation::hasFailed($server) => 'failed',
                ! ServerCreation::isFinished($server) => 'installing',
                $isUpgrading => 'upgrading',
                $server->isPausedUntilPaid() => 'unpaid',
                default => (string) $server->agent_status === '1' ? 'online' : 'offline',
            },
            'location' => ['code' => $server->serverInstance?->region ?? $plan?->region, 'country_code' => $plan?->region_code ?: null],
            'plan' => $plan === null ? null : self::plan($plan),
            'cost' => [
                // What this customer pays, not the plan's price of today; null while nothing is charged.
                'monthly' => $subscription === null ? null : (float) $subscription->monthly_price,
                'until_now' => round((float) $usage?->amount, 2),
                'hours' => $since && $usage->until ? (int) $since->diffInHours($usage->until, true) : 0,
                'since' => $since?->toIso8601String(),
            ],
            'restarting' => $this->restart->isRunning($server),
            'can' => [
                'open' => $this->restart->isUsable($server) && ! $isUpgrading,
                'restart' => $this->restart->isPossible($server) && ! $isUpgrading,
                'upgrade' => $this->upgrades->problem($server) === null,
                'delete' => ! $isUpgrading,
            ],
            'upgrade' => $upgrade === null ? null : $this->upgrade($upgrade),
        ];
    }

    /** @return array{cores: int, ram_mb: int, disk_gb: int} */
    public static function plan(Plan $plan): array
    {
        return ['cores' => (int) $plan->cores, 'ram_mb' => (int) $plan->ram, 'disk_gb' => (int) $plan->disk];
    }

    /** The newest one. @return array<string, mixed> */
    private function upgrade(ServerUpgrade $upgrade): array
    {
        return [
            'status' => $upgrade->status,
            'message' => match ($upgrade->status) {
                ServerUpgrade::FINISHED => 'The upgrade is finished.',
                // The reason is about the reseller's cloud account: the administrator has it.
                ServerUpgrade::FAILED => 'The upgrade did not work. Your server keeps its old plan and its old price. Please try again later, or open a support ticket.',
                default => match ($upgrade->step) {
                    'waiting' => 'The upgrade starts in a moment.',
                    'stopping' => 'Your server is shutting down.',
                    'resizing' => 'Your server gets its new size. This can take some minutes, or longer if the disk is full.',
                    default => 'Your server is starting.',
                },
            },
            'plan' => $upgrade->toPlan ? self::plan($upgrade->toPlan) : null,
            'monthly' => $upgrade->new_price,
            'started_at' => $upgrade->created_at?->toIso8601String(),
            'finished_at' => $upgrade->finished_at?->toIso8601String(),
        ];
    }
}
