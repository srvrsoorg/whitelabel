<?php

namespace App\Services\Server;

use App\Http\Utilities\Client;
use App\Models\Server\Server;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;

/** Deletes a server a person (or the unpaid-credits rule) wants gone: ServerAvatar first, then the machine. */
class ServerRemoval
{
    public function __construct(private readonly CentralApi $api, private readonly CentralServers $central) {}

    /** @throws CentralException ServerAvatar did not confirm it: nothing was deleted */
    public function remove(Server $server, bool $withUsage = false): void
    {
        // One whose creation ended before ServerAvatar knew it has nothing to delete there.
        if ($server->sa_server_id || ServerCreation::isFinished($server)) {
            try {
                $this->api->deleteServer($this->central->idOf($server), $server->ip);
            } catch (CentralException $e) {
                if (! $e->isNotFound()) {
                    throw $e;
                }
            }
        }

        if ($server->serverInstance) {
            Client::deleteServerInstance($server->serverInstance);
        }
        $server->subscription?->delete();
        if ($withUsage) {
            $server->usageSummaries()->delete();
        }
        $server->delete();
    }
}
