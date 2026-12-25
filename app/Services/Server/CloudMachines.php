<?php

namespace App\Services\Server;

use App\Enums\CloudProvider;
use App\Http\Utilities\Client;
use App\Models\Server\ServerInstance;
use App\Services\Cloud\CloudApi;
use App\Services\Cloud\CloudRefused;
use App\Services\Cloud\CloudSilent;
use Aws\Exception\AwsException;
use Throwable;

/** The machines in the reseller's own cloud accounts. */
class CloudMachines
{
    public function __construct(private readonly CloudApi $api) {}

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
        try {
            if ($machine->cloudProvider?->provider === CloudProvider::LIGHTSAIL()) {
                return $this->askLightsail($machine, $atLightsail, $goneIsFine);
            }
            $this->api->machine($machine, $method, $path, $data);

            return null;
        } catch (CloudRefused $e) {
            return $goneIsFine && $e->getCode() === 404 ? null : $e->getMessage();
        } catch (CloudSilent $e) {
            return $e->getMessage();
        } catch (Throwable $e) {
            report($e);

            return 'There was no answer.';
        }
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
