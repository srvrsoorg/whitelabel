<?php

namespace App\Services\Server;

use App\Enums\CloudProvider;
use App\Http\Utilities\Client;
use App\Models\Server\ServerInstance;
use Aws\Exception\AwsException;
use Illuminate\Support\Facades\Http;
use Throwable;

/** The machines in the reseller's own cloud accounts. */
class CloudMachines
{
    private const ENDPOINTS = [
        'digitalocean' => 'https://api.digitalocean.com/v2/droplets/',
        'hetzner' => 'https://api.hetzner.cloud/v1/servers/',
        'linode' => 'https://api.linode.com/v4/linode/instances/',
        'vultr' => 'https://api.vultr.com/v2/instances/',
    ];

    /** Deletes a machine. @return string|null why it may still be running; null: it is gone */
    public function delete(ServerInstance $machine): ?string
    {
        // One that is not there any more is what was wanted.
        return $this->ask($machine, 'DELETE', '', [], 'deleteInstance', goneIsFine: true);
    }

    /** Restarts a machine; its IP address stays. @return string|null why not; null: it restarts now */
    public function restart(ServerInstance $machine): ?string
    {
        [$path, $data] = match ($machine->cloudProvider?->provider) {
            CloudProvider::DIGITALOCEAN() => ['/actions', ['type' => 'reboot']],
            CloudProvider::HETZNER() => ['/actions/reboot', []],
            default => ['/reboot', []],
        };

        return $this->ask($machine, 'POST', $path, $data, 'rebootInstance');
    }

    /** @param  array<string, string>  $data */
    private function ask(ServerInstance $machine, string $method, string $path, array $data, string $atLightsail, bool $goneIsFine = false): ?string
    {
        $account = $machine->cloudProvider;
        if ($account === null) {
            return 'This cloud account is no longer in your panel.';
        }

        try {
            return $account->provider === CloudProvider::LIGHTSAIL()
                ? $this->askLightsail($machine, $atLightsail, $goneIsFine)
                : $this->askByNumber($machine, $method, $path, $data, $goneIsFine);
        } catch (Throwable $e) {
            report($e);

            return 'There was no answer.';
        }
    }

    /** @param  array<string, string>  $data */
    private function askByNumber(ServerInstance $machine, string $method, string $path, array $data, bool $goneIsFine): ?string
    {
        $provider = $machine->cloudProvider->provider;
        $number = (string) $machine->instance_id;
        // Without its number the address would be the one of all machines.
        if (! isset(self::ENDPOINTS[$provider]) || ! preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $number)) {
            return 'The number of the machine is not known.';
        }

        $answer = Http::withToken($machine->cloudProvider->access_key)->acceptJson()->connectTimeout(10)->timeout(60)
            ->send($method, self::ENDPOINTS[$provider].$number.$path, $data === [] ? [] : ['json' => $data]);
        if ($answer->successful() || ($goneIsFine && $answer->status() === 404)) {
            return null;
        }

        // Linode; Hetzner; Vultr; DigitalOcean.
        foreach (['errors.0.reason', 'error.message', 'error', 'message'] as $place) {
            if (is_string($answer->json($place)) && $answer->json($place) !== '') {
                return $answer->json($place)." ({$answer->status()})";
            }
        }

        return "Error {$answer->status()}";
    }

    private function askLightsail(ServerInstance $machine, string $what, bool $goneIsFine): ?string
    {
        $account = $machine->cloudProvider;
        try {
            Client::lightsail($account->access_key, $account->access_secret, $machine->region)->{$what}(['instanceName' => $machine->name]);
        } catch (AwsException $e) {
            return $goneIsFine && $e->getAwsErrorCode() === 'NotFoundException' ? null : ($e->getAwsErrorMessage() ?: 'There was no answer.');
        }

        return null;
    }
}
