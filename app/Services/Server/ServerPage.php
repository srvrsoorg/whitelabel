<?php

namespace App\Services\Server;

use App\Models\Server\Server;

/** What the customer sees on the page of a server, besides its own row. */
class ServerPage
{
    public function __construct(private readonly ServerRestart $restart) {}

    /** @return array<string, mixed> */
    public function of(Server $server): array
    {
        // Also one the reseller no longer sells: this server still has it.
        $plan = $server->plan()->withTrashed()->first();
        $subscription = $server->subscription;
        $usage = $subscription?->usageSummaries()->toBase()->selectRaw('sum(deduct_amount) as amount, min(created_at) as since, max(last_deduct_at) as until')->first();
        $since = $usage?->since ? now()->parse($usage->since) : null;

        return [
            'status' => match (true) {
                ServerCreation::hasFailed($server) => 'failed',
                ! ServerCreation::isFinished($server) => 'installing',
                $server->isPausedUntilPaid() => 'unpaid',
                default => (string) $server->agent_status === '1' ? 'online' : 'offline',
            },
            'location' => ['code' => $server->serverInstance?->region ?? $plan?->region, 'country_code' => $plan?->region_code ?: null],
            'plan' => $plan === null ? null : [
                'cores' => (int) $plan->cores,
                'ram_mb' => (int) $plan->ram,
                'disk_gb' => (int) $plan->disk,
            ],
            'cost' => [
                // What this customer pays, not the plan's price of today; null while nothing is charged.
                'monthly' => $subscription === null ? null : (float) $subscription->monthly_price,
                'until_now' => round((float) $usage?->amount, 2),
                'hours' => $since && $usage->until ? (int) $since->diffInHours($usage->until, true) : 0,
                'since' => $since?->toIso8601String(),
            ],
            'restarting' => $this->restart->isRunning($server),
            'can' => [
                'open' => $this->restart->isUsable($server),
                'restart' => $this->restart->isPossible($server),
            ],
        ];
    }
}
