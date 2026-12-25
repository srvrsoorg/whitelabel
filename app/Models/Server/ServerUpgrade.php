<?php

namespace App\Models\Server;

use App\Models\Admin\Configuration\Plan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A server on its way to a bigger plan. */
class ServerUpgrade extends Model
{
    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const FAILED = 'failed';

    protected $guarded = [];

    protected $casts = [
        'old_price' => 'float', 'new_price' => 'float',
        'step_at' => 'datetime', 'checked_at' => 'datetime', 'finished_at' => 'datetime',
    ];

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<Plan, $this> also one that is no longer sold */
    public function toPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'to_plan_id')->withTrashed();
    }

    /** @return BelongsTo<Plan, $this> */
    public function fromPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'from_plan_id')->withTrashed();
    }

    public function isRunning(): bool
    {
        return $this->status === self::RUNNING;
    }

    public static function isRunningFor(Server $server): bool
    {
        return self::query()->where('server_id', $server->id)->where('status', self::RUNNING)->exists();
    }
}
