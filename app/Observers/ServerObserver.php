<?php

namespace App\Observers;

use App\Models\Server\Server;
use App\Services\WebhookService;
use App\Models\Admin\Webhook\WebhookLog;

class ServerObserver
{
    protected $webhookService;

    /**
     * Create a new observer instance.
     *
     * @param  \App\Services\WebhookService  $webhookService
     * @return void
     */
    public function __construct(WebhookService $webhookService)
    {
        $this->webhookService = $webhookService;
    }

    /**
     * Handle the Server "created" event.
     */
    public function created(Server $server): void
    {
        //
    }

    /**
     * Handle the Server "updated" event.
     */
    public function updated(Server $server): void
    {
        $user = $server->user;
        // Its first time ready: ServerCreation notes that right after.
        if ($server->wasChanged('agent_status') && $server->agent_status === '1' && ! $server->server_creation_mail) {
            $this->webhookService->send('Server', 'Created', [
                'user' => [
                    'user_id' => $user?->id,
                    'user_name' => $user?->name,
                    'user_email' => $user?->email,
                ],
                'server' => [
                    'id'    => $server->id,
                    'name'  => $server->name,
                    'ip' => $server->ip,
                    'provider' => $server->provider_name,
                    'web_server' => $server->web_server,
                    'version' => $server->version,
                    'created_at' => $server->created_at,
                ]
            ]);
        }
    }

    /**
     * Handle the Server "deleted" event.
     */
    public function deleted(Server $server): void
    {
        $user = $server->user;
        $this->webhookService->send('Server', 'Deleted', [
            'user' => [
                'user_id' => $user?->id,
                'user_name' => $user?->name,
                'user_email' => $user?->email,
            ],
            'server' => [
                'id'    => $server->id,
                'name'  => $server->name,
                'ip' => $server->ip,
                'provider' => $server->provider_name,
                'web_server' => $server->web_server,
                'version' => $server->version,
                'deleted_at' => $server->deleted_at,
            ]
        ]);
    }

    /**
     * Handle the Server "restored" event.
     */
    public function restored(Server $server): void
    {
        //
    }

    /**
     * Handle the Server "force deleted" event.
     */
    public function forceDeleted(Server $server): void
    {
        //
    }
}
