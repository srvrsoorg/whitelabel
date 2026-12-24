<?php

namespace App\Jobs\Server;

use App\Models\Server\Server;
use App\Services\Central\CentralException;
use App\Services\Server\ServerCreation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Follows an installation, also when nobody has its page open, until the server is ready or failed. */
class ServerUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Three hours of half minutes; the server's page still asks after that. */
    public const CHECKS = 360;

    public bool $deleteWhenMissingModels = true;

    public function __construct(protected Server $server, protected int $check = 1) {}

    public function handle(ServerCreation $creation): void
    {
        try {
            $creation->refresh($this->server);
        } catch (CentralException $e) {
            // Not an answer about the server: ask again.
            report($e);
        }

        $server = $this->server;
        if ($this->check < self::CHECKS && ! ServerCreation::isFinished($server) && ! ServerCreation::hasFailed($server)) {
            self::dispatch($server, $this->check + 1)->onQueue('server')->delay(now()->addSeconds(30));
        }
    }
}
