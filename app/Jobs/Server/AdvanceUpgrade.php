<?php

namespace App\Jobs\Server;

use App\Models\Server\ServerUpgrade;
use App\Services\Server\ServerUpgrades;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Looks at an upgrade every few seconds until it is over. The scheduler starts this again when it stops. */
class AdvanceUpgrade implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public bool $deleteWhenMissingModels = true;

    public function __construct(protected ServerUpgrade $upgrade) {}

    public function handle(ServerUpgrades $upgrades): void
    {
        $upgrades->advance($this->upgrade);
        if ($this->upgrade->isRunning()) {
            self::dispatch($this->upgrade)->onQueue('server')->delay(now()->addSeconds(ServerUpgrades::PAUSE));
        }
    }
}
