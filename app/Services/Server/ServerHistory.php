<?php

namespace App\Services\Server;

use App\Models\Admin\Configuration\Plan;
use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;
use App\Models\Ticket;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** What the administrator sees of a server's past. Times are in the administrator's timezone, as in every list. */
class ServerHistory
{
    /** @return array<string, mixed> the price of today, what was charged until now, and a row for each month */
    public function billing(Server $server): array
    {
        $subscription = $server->subscription;
        // As saved, in UTC: the model shows its times in the timezone of who asks.
        $rows = $subscription?->usageSummaries()->toBase()->orderByDesc('started_at')->orderByDesc('id')
            ->get(['id', 'started_at', 'created_at', 'last_deduct_at', 'deduct_amount']) ?? collect();
        $since = $rows->min('created_at');
        $until = $rows->max('last_deduct_at');

        return [
            'subscription_id' => $subscription?->id,
            'monthly_price' => $subscription === null ? null : (float) $subscription->monthly_price,
            'total_hours' => self::hours($since, $until),
            'total_charges' => round((float) $rows->sum('deduct_amount'), 3),
            'since' => self::time($since),
            'months' => $rows->map(fn (object $row): array => [
                'id' => $row->id,
                // A month is a month in UTC: that is how it is charged.
                'month' => CarbonImmutable::parse($row->started_at, 'UTC')->format('Y-m'),
                'from' => self::time($row->created_at),
                'until' => self::time($row->last_deduct_at),
                'hours' => self::hours($row->created_at, $row->last_deduct_at),
                'amount' => (float) $row->deduct_amount,
            ])->all(),
        ];
    }

    /** @return array<int, array<string, mixed>> the newest first */
    public function upgrades(Server $server): array
    {
        return ServerUpgrade::query()->where('server_id', $server->id)->with(['fromPlan', 'toPlan'])->latest('id')->get()
            ->map(fn (ServerUpgrade $upgrade): array => [
                'id' => $upgrade->id,
                'status' => $upgrade->status,
                // For the administrator: it can be about the cloud account.
                'error' => $upgrade->status === ServerUpgrade::FAILED ? $upgrade->error : null,
                'from_plan' => self::plan($upgrade->fromPlan),
                'to_plan' => self::plan($upgrade->toPlan),
                'old_price' => $upgrade->old_price,
                'new_price' => $upgrade->new_price,
                'started_at' => self::time($upgrade->created_at),
                'finished_at' => self::time($upgrade->finished_at),
            ])->all();
    }

    /** The one with the newest reply first, as in the list of all tickets. */
    public function tickets(Server $server, int $perPage): LengthAwarePaginator
    {
        return Ticket::query()->where('server_id', $server->id)
            ->select(['id', 'title', 'department', 'status', 'created_at'])
            ->withMax('replies', 'created_at')
            ->orderByDesc('replies_max_created_at')->orderByDesc('id')
            ->paginate($perPage)
            ->through(fn (Ticket $ticket): array => [
                'id' => $ticket->id,
                'title' => $ticket->title,
                'department' => $ticket->department,
                'status' => $ticket->status,
                'created_at' => self::time($ticket->getRawOriginal('created_at')),
                'last_reply_at' => self::time($ticket->replies_max_created_at),
            ]);
    }

    /** @return array{cores: int, ram_mb: int, disk_gb: int}|null */
    private static function plan(?Plan $plan): ?array
    {
        return $plan === null ? null : ServerPage::plan($plan);
    }

    private static function hours(?string $from, ?string $until): int
    {
        return $from === null || $until === null ? 0 : (int) CarbonImmutable::parse($from, 'UTC')->diffInHours(CarbonImmutable::parse($until, 'UTC'), true);
    }

    private static function time(DateTimeInterface|string|null $time): ?string
    {
        return $time === null ? null : CarbonImmutable::parse($time, 'UTC')->timezone(auth()->user()?->timezone ?: 'UTC')->format('Y-m-d H:i:s');
    }
}
