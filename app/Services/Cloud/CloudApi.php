<?php

namespace App\Services\Cloud;

use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Server\ServerInstance;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Requests to the cloud companies with a REST API, signed in as the reseller. */
class CloudApi
{
    /** Where the API is, and where a machine is in it. */
    private const PLACES = [
        'digitalocean' => ['https://api.digitalocean.com/v2/', 'droplets/'],
        'hetzner' => ['https://api.hetzner.cloud/v1/', 'servers/'],
        'linode' => ['https://api.linode.com/v4/', 'linode/instances/'],
        'vultr' => ['https://api.vultr.com/v2/', 'instances/'],
    ];

    /**
     * About one machine.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws CloudRefused|CloudSilent
     */
    public function machine(ServerInstance $machine, string $method, string $path = '', array $data = []): array
    {
        $account = $machine->cloudProvider;
        if ($account === null) {
            throw new CloudRefused('This cloud account is no longer in your panel.');
        }
        // Without its number the address would be the one of all machines.
        if (! isset(self::PLACES[$account->provider]) || ! preg_match('/\A[A-Za-z0-9-]{1,64}\z/', (string) $machine->instance_id)) {
            throw new CloudRefused('The number of the machine is not known.');
        }

        return $this->send($account, $method, self::PLACES[$account->provider][1].$machine->instance_id.$path, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     *
     * @throws CloudRefused with the status as its code
     * @throws CloudSilent
     */
    public function send(CloudProvider $account, string $method, string $path, array $data = [], array $headers = []): array
    {
        try {
            $answer = Http::withToken($account->access_key)->acceptJson()->withHeaders($headers)->connectTimeout(10)->timeout(60)
                ->send($method, self::PLACES[$account->provider][0].$path, $data === [] ? [] : ['json' => $data]);
        } catch (ConnectionException $e) {
            report($e);

            throw new CloudSilent;
        }
        if ($answer->successful()) {
            return (array) $answer->json();
        }

        $message = "Error {$answer->status()}";
        // Linode; Hetzner; Vultr; DigitalOcean.
        foreach (['errors.0.reason', 'error.message', 'error', 'message'] as $place) {
            if (is_string($answer->json($place)) && $answer->json($place) !== '') {
                $message = $answer->json($place)." ({$answer->status()})";
                break;
            }
        }

        throw $answer->serverError() || $answer->status() === 429 ? new CloudSilent($message) : new CloudRefused($message, $answer->status());
    }
}
