<?php

namespace App\Services\Server;

use App\Models\Server\Server;

/**
 * The list on the installation page: what is done, what runs now, what comes. Two steps of the
 * panel itself, then the eight parts the installer reports (they start at 3).
 */
class InstallSteps
{
    public const MACHINE = 1;

    public const CONNECT = 2;

    /** The installer's own names, in its order. */
    private const PARTS = [
        'Checking the server', 'Installing system packages', 'Installing Node.js', 'Downloading the panel',
        'Setting up services', 'Setting up HTTPS', 'Setting up the panel', 'Securing and checking',
    ];

    public const META = 'install_step';

    /** Kept, so that a failed installation still says where it stopped. It never goes back. */
    public function reached(Server $server, int $step): void
    {
        if ($step > $this->current($server)) {
            $server->metas()->updateOrCreate(['name' => self::META], ['value' => $step]);
        }
    }

    /** What the installer reports. One that counts its parts in another way only says that it runs. */
    public function reported(Server $server, int $part, int $total): void
    {
        if ($part > 0) {
            $this->reached($server, self::CONNECT + ($total === count(self::PARTS) ? min($part, $total) : 1));
        }
    }

    /** @return list<array{title: string, status: 'done'|'running'|'waiting'|'failed'}> */
    public function of(Server $server): array
    {
        $current = $this->current($server);
        $isFinished = ServerCreation::isFinished($server);
        $hasFailed = ServerCreation::hasFailed($server);
        $titles = ['Creating the machine', 'Connecting to the machine', ...self::PARTS];

        return array_map(fn (string $title, int $step) => ['title' => $title, 'status' => match (true) {
            $isFinished || $step < $current => 'done',
            $step > $current => 'waiting',
            default => $hasFailed ? 'failed' : 'running',
        }], $titles, range(1, count($titles)));
    }

    private function current(Server $server): int
    {
        return (int) ($server->metas()->where('name', self::META)->value('value') ?? self::MACHINE);
    }
}
