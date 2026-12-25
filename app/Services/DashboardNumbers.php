<?php

namespace App\Services;

use App\Models\Billing\Transaction;
use App\Models\Server\Server;
use App\Models\Server\Subscription;
use App\Models\Ticket;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The numbers of the administrator's dashboard. A day is a day where the administrator lives. */
class DashboardNumbers
{
    public const MODELS = ['User', 'Transaction', 'Server', 'Subscription', 'Ticket'];

    /** What a chart can show. */
    public const RANGES = ['sevenDay', 'last30Days', 'sixMonth', 'thisYear'];

    private readonly CarbonImmutable $today;

    public function __construct()
    {
        $this->today = CarbonImmutable::now(auth()->user()?->timezone ?: 'UTC')->startOfDay();
    }

    /**
     * Today, the last 7 and 30 days and 6 months, each against the same time before it.
     *
     * @return array<string, int|float>
     */
    public function summary(string $model): array
    {
        $tomorrow = $this->today->addDay();
        $name = strtolower($model);
        // The name in the answer => its first day, and the first day of the time before it.
        $periods = [
            'today' => [$this->today, $this->today->subDay(), 'yesterday'],
            'last7Days' => [$tomorrow->subDays(7), $tomorrow->subDays(14), 'previous7Days'],
            'last30Days' => [$tomorrow->subDays(30), $tomorrow->subDays(60), 'previous30Days'],
            'last6Months' => [$tomorrow->subMonthsNoOverflow(6), $tomorrow->subMonthsNoOverflow(12), 'previous6Months'],
        ];

        $numbers = [];
        foreach ($periods as $period => [$from, $fromBefore, $before]) {
            $now = $this->number($model, $from, $tomorrow);
            $then = $this->number($model, $fromBefore, $from);
            $numbers += ["{$name}_{$period}" => $now, "{$name}_{$before}" => $then, "{$name}_{$period}_percentage" => self::change($then, $now)];
        }

        return $numbers + ["{$name}_total" => $this->number($model)];
    }

    /** @return Collection<int, array<string, int|float|string>> a row for each day, also with nothing in it: a line would go through it */
    public function chart(string $model, string $range): Collection
    {
        $tomorrow = $this->today->addDay();
        $from = match ($range) {
            'sevenDay' => $tomorrow->subDays(7),
            'last30Days' => $tomorrow->subDays(30),
            'sixMonth' => $tomorrow->subMonthsNoOverflow(6),
            'thisYear' => $this->today->startOfYear(),
        };
        $sum = $this->sumOf($model);

        $days = $this->query($model)->toBase()
            ->whereRaw("{$this->dateOf($model)} >= ?", [$from->utc()])
            ->selectRaw("date(convert_tz({$this->dateOf($model)}, '+00:00', ?)) as date", [$this->today->format('P')])
            ->selectRaw($sum === null ? 'count(*) as number' : "sum({$sum}) as number")
            ->groupBy('date')->pluck('number', 'date');

        return collect($from->toPeriod($this->today))->map(fn ($day): array => [
            'date' => $day->toDateString(),
            $sum === null ? 'count' : 'total_amount' => $sum === null ? (int) ($days[$day->toDateString()] ?? 0) : round((float) ($days[$day->toDateString()] ?? 0), 3),
        ])->values();
    }

    /** @return Collection<int, User> the customers of each country, the most first, with their part in percent */
    public function customersByCountry(): Collection
    {
        $countries = $this->query('User')->select('country_name')->selectRaw('count(*) as total')->groupBy('country_name')->orderByDesc('total')->get();
        $all = $countries->sum('total');

        return $countries->each(fn (User $country) => $country->percentage = round($country->total / $all * 100, 2));
    }

    /** @return array{connected: int, disconnected: int, installing: int} */
    public function connections(): array
    {
        $counts = $this->query('Server')->toBase()->selectRaw("case agent_status when '1' then 'connected' when '0' then 'disconnected' else 'installing' end as state, count(*) as total")
            ->groupBy('state')->pluck('total', 'state');

        return ['connected' => (int) ($counts['connected'] ?? 0), 'disconnected' => (int) ($counts['disconnected'] ?? 0), 'installing' => (int) ($counts['installing'] ?? 0)];
    }

    /** In percent. From nothing to something is +100, from nothing to nothing is no change. */
    public static function change(int|float $before, int|float $now): float
    {
        if ((float) $before === 0.0) {
            return (float) $now === 0.0 ? 0.0 : 100.0;
        }

        return round(($now - $before) / $before * 100, 2);
    }

    private function number(string $model, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): int|float
    {
        $query = $this->query($model);
        if ($from !== null) {
            $query->whereRaw("{$this->dateOf($model)} >= ? and {$this->dateOf($model)} < ?", [$from->utc(), $to->utc()]);
        }
        $sum = $this->sumOf($model);

        return $sum === null ? $query->count() : round((float) $query->sum($sum), 3);
    }

    /** What counts: customers, payments that came in, and servers that are (or will be) there. */
    private function query(string $model): Builder
    {
        return match ($model) {
            'User' => User::query()->where('role', '!=', 'administrator'),
            'Transaction' => Transaction::query()->where('status', 1),
            'Server' => Server::query()->where('agent_status', '!=', 'failed'),
            'Subscription' => Subscription::query(),
            'Ticket' => Ticket::query(),
        };
    }

    /** Money is summed: what the reseller keeps of a payment, after the discount and without the tax. */
    private function sumOf(string $model): ?string
    {
        return ['Transaction' => 'base_amount', 'Subscription' => 'monthly_price'][$model] ?? null;
    }

    /** A payment counts on the day it came in, not when the order was made. */
    private function dateOf(string $model): string
    {
        return $model === 'Transaction' ? 'coalesce(paid_at, created_at)' : 'created_at';
    }
}
