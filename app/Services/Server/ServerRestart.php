<?php

namespace App\Services\Server;

use App\Models\Server\Server;
use App\Models\Server\ServerUpgrade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** A customer restarts an own server. */
class ServerRestart
{
    /** So long it counts as restarting, and is not restarted again. */
    private const SECONDS = 120;

    public function __construct(private readonly CloudMachines $machines) {}

    /** Ready, and paid. */
    public function isUsable(Server $server): bool
    {
        return ServerCreation::isFinished($server) && ! $server->isPausedUntilPaid();
    }

    public function isRunning(Server $server): bool
    {
        return Cache::has($this->key($server));
    }

    public function isPossible(Server $server): bool
    {
        return $this->isUsable($server) && $server->serverInstance !== null && ! $this->isRunning($server);
    }

    /** @return string|null why not, for the customer; null: it restarts now */
    public function start(Server $server): ?string
    {
        if ($server->isPausedUntilPaid()) {
            return 'Please add credits first. Then you can use this server again.';
        }
        if (! ServerCreation::isFinished($server)) {
            return 'This server is not ready yet.';
        }
        if ($server->serverInstance === null) {
            return 'This server cannot be restarted here. Please open a support ticket.';
        }
        if (ServerUpgrade::isRunningFor($server)) {
            return 'This server is being upgraded now.';
        }
        // One at a time, also with two clicks in the same moment.
        if (! Cache::add($this->key($server), true, self::SECONDS)) {
            return 'This server is already restarting. Please wait two minutes.';
        }

        $error = $this->machines->restart($server->serverInstance);
        if ($error === null) {
            return null;
        }
        Cache::forget($this->key($server));
        // The reason is about the reseller's cloud account: not for the customer.
        Log::warning('A server could not be restarted.', ['server' => $server->id, 'machine' => $server->serverInstance->name, 'error' => $error]);

        return 'The server could not be restarted. Please try again. If it does not work, please open a support ticket.';
    }

    private function key(Server $server): string
    {
        return "server-restart:{$server->id}";
    }
}
