<?php

namespace App\Services\Cloud;

use App\Models\Server\ServerInstance;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Gives a machine a bigger size, with a bigger disk. Every company does it in its own way:
 *
 * - DigitalOcean turns the machine off, and leaves it off.
 * - Hetzner wants it off before, and turns it on.
 * - Linode copies it while it runs, then restarts it. The new size shows long before that.
 * - Vultr does all by itself. That can take half an hour.
 *
 * Lightsail can't: it makes a new machine, with another IP address.
 *
 * Every method throws CloudRefused and CloudSilent.
 */
class CloudResize
{
    private const COMPANIES = ['digitalocean', 'hetzner', 'linode', 'vultr'];

    public function __construct(private readonly CloudApi $api) {}

    public function isPossible(?ServerInstance $machine): bool
    {
        return $machine !== null && in_array($machine->cloudProvider?->provider, self::COMPANIES, true);
    }

    /** @return array<int, string>|null the sizes this machine can get now; null when the company has no such list */
    public function sizes(ServerInstance $machine): ?array
    {
        $account = $machine->cloudProvider;

        if ($account->provider === 'vultr') {
            return $this->api->machine($machine, 'GET', '/upgrades?type=plans')['upgrades']['plans'] ?? [];
        }
        if ($account->provider === 'digitalocean') {
            $now = $this->api->machine($machine, 'GET')['droplet'];

            return collect($this->api->send($account, 'GET', 'sizes?per_page=200')['sizes'])
                ->filter(fn (array $size) => $size['available'] && in_array($now['region']['slug'], $size['regions'], true))
                ->pluck('slug')
                // The two kinds of plans can't be mixed.
                ->filter(fn (string $slug) => str_starts_with($slug, 's5-') === str_starts_with($now['size_slug'], 's5-'))
                ->values()->all();
        }
        if ($account->provider === 'hetzner') {
            $now = $this->api->machine($machine, 'GET')['server'];
            $place = $now['location']['name'] ?? $now['datacenter']['location']['name'] ?? $machine->region;

            return collect($this->api->send($account, 'GET', 'server_types?per_page=50')['server_types'])
                ->filter(fn (array $size) => $size['architecture'] === $now['server_type']['architecture']
                    && collect($size['locations'] ?? [])->contains(fn (array $location) => $location['name'] === $place && ($location['available'] ?? false)))
                ->flatMap(self::hetznerNames(...))->values()->all();
        }

        return null;
    }

    public function mustBeOff(ServerInstance $machine): bool
    {
        return $machine->cloudProvider->provider === 'hetzner';
    }

    /** Asks the machine to shut down properly. */
    public function turnOff(ServerInstance $machine): void
    {
        $this->api->machine($machine, 'POST', '/actions/shutdown');
    }

    public function isOn(ServerInstance $machine): bool
    {
        $now = $this->api->machine($machine, 'GET');

        return match ($machine->cloudProvider->provider) {
            'digitalocean' => $now['droplet']['status'] === 'active',
            'hetzner' => $now['server']['status'] === 'running',
            'linode' => $now['status'] === 'running',
            'vultr' => $now['instance']['power_status'] === 'running' && $now['instance']['server_status'] !== 'locked',
        };
    }

    public function turnOn(ServerInstance $machine): void
    {
        match ($machine->cloudProvider->provider) {
            'digitalocean' => $this->api->machine($machine, 'POST', '/actions', ['type' => 'power_on']),
            'hetzner' => $this->api->machine($machine, 'POST', '/actions/poweron'),
            'linode' => $this->api->machine($machine, 'POST', '/boot'),
            'vultr' => $this->api->machine($machine, 'POST', '/start'),
        };
    }

    /** @return string|null the company's number of it */
    public function start(ServerInstance $machine, string $size): ?string
    {
        $answer = match ($machine->cloudProvider->provider) {
            'digitalocean' => $this->api->machine($machine, 'POST', '/actions', ['type' => 'resize', 'size' => $size, 'disk' => true]),
            'hetzner' => $this->api->machine($machine, 'POST', '/actions/change_type', ['server_type' => $size, 'upgrade_disk' => true]),
            'linode' => $this->api->machine($machine, 'POST', '/resize', ['type' => $size, 'allow_auto_disk_resize' => true, 'migration_type' => 'warm']),
            'vultr' => $this->api->machine($machine, 'PATCH', '', ['plan' => $size]),
        };

        return isset($answer['action']['id']) ? (string) $answer['action']['id'] : null;
    }

    /** @throws CloudRefused also when it was started and went wrong */
    public function progress(ServerInstance $machine, string $size, ?string $reference, CarbonInterface $since): ResizeProgress
    {
        return match ($machine->cloudProvider->provider) {
            'digitalocean' => $this->atDigitalOcean($machine, $size, $reference),
            'hetzner' => $this->atHetzner($machine, $size, $reference),
            'linode' => $this->atLinode($machine, $since),
            'vultr' => $this->atVultr($machine, $size),
        };
    }

    private function atDigitalOcean(ServerInstance $machine, string $size, ?string $reference): ResizeProgress
    {
        $state = $reference === null ? null : $this->api->machine($machine, 'GET', "/actions/{$reference}")['action']['status'];
        if ($state === 'errored') {
            throw new CloudRefused('DigitalOcean could not change the size.');
        }
        if ($state === 'in-progress') {
            return ResizeProgress::BUSY;
        }
        $now = $this->api->machine($machine, 'GET')['droplet'];

        return match (true) {
            // It says "completed" some seconds before the machine has its new size.
            $now['locked'] => ResizeProgress::BUSY,
            $now['size_slug'] === $size => ResizeProgress::DONE,
            default => ResizeProgress::IDLE,
        };
    }

    private function atHetzner(ServerInstance $machine, string $size, ?string $reference): ResizeProgress
    {
        if ($reference !== null) {
            $action = $this->api->machine($machine, 'GET', "/actions/{$reference}")['action'];
            if ($action['status'] === 'error') {
                throw new CloudRefused($action['error']['message'] ?? 'Hetzner could not change the size.');
            }
            if ($action['status'] === 'running') {
                return ResizeProgress::BUSY;
            }
        }
        $now = $this->api->machine($machine, 'GET')['server'];

        return match (true) {
            in_array($now['status'], ['rebuilding', 'migrating'], true) => ResizeProgress::BUSY,
            in_array($size, self::hetznerNames($now['server_type']), true) => ResizeProgress::DONE,
            default => ResizeProgress::IDLE,
        };
    }

    /**
     * Plans keep the number of a size (109), Hetzner also takes its name (cpx22): both mean the same.
     *
     * @param  array<string, mixed>  $size
     * @return list<string>
     */
    private static function hetznerNames(array $size): array
    {
        return [$size['name'], (string) $size['id']];
    }

    private function atLinode(ServerInstance $machine, CarbonInterface $since): ResizeProgress
    {
        // The machine shows its new size at once, so only this list says when it is done.
        $filter = ['entity.id' => (int) $machine->instance_id, 'entity.type' => 'linode', '+order_by' => 'created', '+order' => 'desc'];
        $events = $this->api->send($machine->cloudProvider, 'GET', 'account/events?page_size=25', headers: ['X-Filter' => (string) json_encode($filter)])['data'];
        $events = collect($events)->filter(fn (array $event) => now()->parse($event['created'].' UTC')->gte($since->copy()->subMinute()));
        $event = $events->firstWhere('action', 'linode_resize');

        return match ($event['status'] ?? null) {
            null => ResizeProgress::IDLE,
            'finished' => $this->isRestartedAtLinode($events, $event) ? ResizeProgress::DONE : ResizeProgress::BUSY,
            'failed' => throw new CloudRefused(($event['message'] ?? '') ?: 'Linode could not change the size.'),
            default => ResizeProgress::BUSY,
        };
    }

    /**
     * Some seconds after the copy is finished, Linode restarts the machine.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     * @param  array<string, mixed>  $resize
     */
    private function isRestartedAtLinode(Collection $events, array $resize): bool
    {
        $ended = now()->parse($resize['created'].' UTC')->addSeconds((int) ($resize['duration'] ?? 0));
        $restarts = $events->filter(fn (array $event) => str_contains($event['action'], 'boot') && now()->parse($event['created'].' UTC')->gte($ended->copy()->subSeconds(15)));

        return $restarts->isEmpty()
            // One that was off is not restarted.
            ? $ended->lte(now()->subMinutes(2))
            : $restarts->every(fn (array $event) => in_array($event['status'], ['finished', 'failed', 'notification'], true));
    }

    private function atVultr(ServerInstance $machine, string $size): ResizeProgress
    {
        $now = $this->api->machine($machine, 'GET')['instance'];

        return match (true) {
            $now['server_status'] === 'locked' || $now['status'] === 'resizing' => ResizeProgress::BUSY,
            $now['plan'] === $size => ResizeProgress::DONE,
            default => ResizeProgress::IDLE,
        };
    }
}
