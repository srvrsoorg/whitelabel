<?php

namespace App\Services\Server;

use App\Enums\RemovalReason;
use App\Mail\Admin\Server\MachineStillRunning;
use App\Models\Server\Server;
use App\Models\User;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Deletes a server a person (or the unpaid-credits rule) wants gone: ServerAvatar first, then the machine. */
class ServerRemoval
{
    public function __construct(private readonly CentralApi $api, private readonly CentralServers $central, private readonly CloudMachines $machines) {}

    /**
     * The server is gone after this. When only its machine could not be deleted, the administrator is
     * told: they can look at the cloud account, the customer can't.
     *
     * @throws CentralException ServerAvatar did not confirm it: nothing was deleted
     */
    public function remove(Server $server, RemovalReason $reason, bool $withUsage = false): void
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

        $this->removeMachine($server, $reason);
        $server->subscription?->delete();
        if ($withUsage) {
            $server->usageSummaries()->delete();
        }
        $server->delete();
    }

    public function removeMachine(Server $server, RemovalReason $reason): void
    {
        $machine = $server->serverInstance;
        if ($machine === null) {
            return;
        }

        $error = $this->machines->delete($machine);
        if ($error !== null) {
            Log::warning('A machine could not be deleted in the cloud account.', ['server' => $server->id, 'machine' => $machine->name, 'number' => $machine->instance_id, 'error' => $error]);
            if ($admin = User::where('role', 'administrator')->first()) {
                rescue(fn () => Mail::to($admin)->queue((new MachineStillRunning($admin, $server->user, $server, $machine, $reason, $error))->onQueue('default')));
            }
        }
        $machine->delete();
    }
}
