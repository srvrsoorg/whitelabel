<?php

namespace App\Console\Commands;

use App\Models\Server\Server;
use App\Services\Server\ServerCreation;
use Illuminate\Console\Command;

class SettleCreations extends Command
{
    protected $signature = 'servers:settle-creations';

    protected $description = 'Settle new servers whose job was lost: ready ones are charged, those that never started fail and give their machine back.';

    public function handle(ServerCreation $creation): int
    {
        // One that can't be asked about stops no other; the next run asks again.
        ServerCreation::overdue()->eachById(fn (Server $server) => rescue(fn () => $creation->refresh($server)));

        return self::SUCCESS;
    }
}
