<?php

namespace App\Services\Server;

use App\Models\Server\Server;
use DivineOmega\SSHConnection\SSHConnection;
use RuntimeException;

/** Starts ServerAvatar's install command on a new machine. */
class RemoteInstall
{
    /** In the background there, so the installation goes on when this connection ends. */
    public function start(Server $server, string $command): void
    {
        $connection = (new SSHConnection)
            ->to($server->ip)
            ->onPort(22)
            ->as($server->cloudProvider->provider === 'lightsail' ? 'ubuntu' : 'root')
            ->withPrivateKey(storage_path('app/cloud_provider_ssh_keys/'.$server->cloudProvider->key))
            ->timeout(30)
            ->connect();

        $output = $connection->run('nohup setsid bash -c '.escapeshellarg($command).' > /tmp/serveravatar-install.log 2>&1 < /dev/null & echo started')->getOutput();
        if (! str_contains((string) $output, 'started')) {
            throw new RuntimeException('The install command could not be started.');
        }
    }
}
