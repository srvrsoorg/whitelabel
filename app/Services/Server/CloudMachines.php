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
        $account = $machine->cloudProvider;
        if ($account === null) {
            return 'This cloud account is no longer in your panel.';
        }

        try {
            return $account->provider === CloudProvider::LIGHTSAIL()
                ? $this->deleteAtLightsail($machine)
                : $this->deleteByNumber($account->provider, $account->access_key, (string) $machine->instance_id);
        } catch (Throwable $e) {
            report($e);

            return 'There was no answer.';
        }
    }

    private function deleteByNumber(string $provider, string $key, string $number): ?string
    {
        // Without its number the address would be the one of all machines.
        if (! isset(self::ENDPOINTS[$provider]) || ! preg_match('/\A[A-Za-z0-9-]{1,64}\z/', $number)) {
            return 'The number of the machine is not known.';
        }

        $answer = Http::withToken($key)->acceptJson()->connectTimeout(10)->timeout(60)->delete(self::ENDPOINTS[$provider].$number);
        if ($answer->successful() || $answer->status() === 404) {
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

    private function deleteAtLightsail(ServerInstance $machine): ?string
    {
        $account = $machine->cloudProvider;
        try {
            Client::lightsail($account->access_key, $account->access_secret, $machine->region)->deleteInstance(['instanceName' => $machine->name]);
        } catch (AwsException $e) {
            return $e->getAwsErrorCode() === 'NotFoundException' ? null : ($e->getAwsErrorMessage() ?: 'There was no answer.');
        }

        return null;
    }
}
