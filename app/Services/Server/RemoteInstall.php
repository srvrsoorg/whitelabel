<?php

namespace App\Services\Server;

use App\Models\Server\Server;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

/** Starts ServerAvatar's install command on a new machine. */
class RemoteInstall
{
    /**
     * The machine is called as the customer called the server: its panel shows this name. The name at the
     * cloud company has random letters, because it must be the only one there.
     */
    public static function withName(string $name, string $command): string
    {
        $name = trim(substr((string) preg_replace('/[^a-z0-9.]+/', '-', strtolower($name)), 0, 63), '-.');
        if ($name === '') {
            return $command;
        }

        // "sudo" looks the own name up. An installation never fails because of the name.
        return "sudo -n hostnamectl set-hostname {$name} && printf '127.0.1.1 %s\\n' {$name} | sudo -n tee -a /etc/hosts >/dev/null; {$command}";
    }

    /** In the background there, so the installation goes on when this connection ends. */
    public function start(Server $server, string $command): void
    {
        $user = $server->cloudProvider->provider === 'lightsail' ? 'ubuntu' : 'root';
        $key = PublicKeyLoader::loadPrivateKey(file_get_contents(storage_path('app/cloud_provider_ssh_keys/'.$server->cloudProvider->key)));
        $connection = new SSH2($server->ip, 22, 30);
        if (! $connection->login($user, $key)) {
            throw new RuntimeException('The new server refused the login.');
        }

        $connection->setTimeout(30);
        $output = $connection->exec('nohup setsid bash -c '.escapeshellarg(self::withName($server->name, $command)).' > /tmp/serveravatar-install.log 2>&1 < /dev/null & echo started');
        if (! str_contains((string) $output, 'started')) {
            throw new RuntimeException('The install command could not be started.');
        }
    }
}
