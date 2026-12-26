<?php

namespace App\Jobs\Server;

use App\Models\Server\Server;
use App\Services\Server\InstallSteps;
use App\Services\Server\RemoteInstall;
use App\Services\Server\ServerCreation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/** Starts the installation on a new machine; it may need some minutes before it takes a login. */
class InstanceInstall implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 12;

    public int $backoff = 30;

    public bool $deleteWhenMissingModels = true;

    public function __construct(protected Server $server) {}

    public function handle(RemoteInstall $remote): void
    {
        $server = $this->server;
        $command = $server->metas()->where('name', 'install_command')->value('value');
        if ($command === null || ServerCreation::isFinished($server) || ServerCreation::hasFailed($server)) {
            return;
        }

        $remote->start($server, $command);
        // Started once: a second run would find no command.
        $server->metas()->where('name', 'install_command')->delete();
        $server->update(['ssh_status' => 'installing', 'agent_status' => 'installing']);
        app(InstallSteps::class)->reached($server, InstallSteps::CONNECT + 1);
        ServerUpdate::dispatch($server)->onQueue('server')->delay(now()->addMinute());
    }

    public function failed(?Throwable $e): void
    {
        app(ServerCreation::class)->failed($this->server, 'The new server did not accept a connection. Please try again.');
    }
}
