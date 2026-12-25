<?php

namespace App\Console\Commands;

use App\Jobs\Server\AdvanceUpgrade;
use App\Models\Server\ServerUpgrade;
use Illuminate\Console\Command;

class ContinueUpgrades extends Command
{
    protected $signature = 'servers:continue-upgrades';

    protected $description = 'Continue the upgrades nobody has looked at for two minutes, e.g. after a restart of the queue.';

    public function handle(): int
    {
        ServerUpgrade::query()->where('status', ServerUpgrade::RUNNING)
            ->whereRaw('coalesce(checked_at, created_at) <= ?', [now()->subMinutes(2)])
            ->each(fn (ServerUpgrade $upgrade) => AdvanceUpgrade::dispatch($upgrade)->onQueue('server'));

        return self::SUCCESS;
    }
}
