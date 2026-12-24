<?php

namespace App\Services\Server;

use App\Models\Server\Server;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;

/**
 * Which server in ServerAvatar a customer's server here is.
 *
 * The licence reaches every customer's servers, so the number is never taken from a request, and one
 * server in ServerAvatar belongs to one server (one customer) here.
 */
class CentralServers
{
    public function __construct(private readonly CentralApi $api) {}

    /**
     * The server's number in ServerAvatar. One made before v8 is looked up by its IP the first time;
     * its old number is never used.
     *
     * @throws CentralException
     */
    public function idOf(Server $server): int
    {
        if ($server->sa_id_updated && $server->sa_server_id) {
            return (int) $server->sa_server_id;
        }
        // Two servers here with one address: nobody can say whose it is.
        if (! filter_var($server->ip, FILTER_VALIDATE_IP) || Server::query()->where('ip', $server->ip)->count() !== 1) {
            throw CentralException::notLinked();
        }

        try {
            $id = (int) ($this->api->findByIp($server->ip)['id'] ?? 0);
        } catch (CentralException $e) {
            throw $e->isNotFound() ? CentralException::notLinked() : $e;
        }
        $this->link($server, $id);

        return $id;
    }

    /** @throws CentralException another server here already is that one */
    public function link(Server $server, int $id): void
    {
        if ($id <= 0 || Server::query()->where('sa_server_id', $id)->where('sa_id_updated', true)->whereKeyNot($server->id)->exists()) {
            throw CentralException::notLinked();
        }
        $server->forceFill(['sa_server_id' => $id, 'sa_id_updated' => true])->save();
    }
}
