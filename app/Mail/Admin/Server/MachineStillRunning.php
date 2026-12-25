<?php

namespace App\Mail\Admin\Server;

use App\Enums\RemovalReason;
use App\Models\Server\Server;
use App\Models\Server\ServerInstance;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/** To the administrator: a server was deleted, but its machine still runs in the cloud account and costs money. */
class MachineStillRunning extends Mailable
{
    use Queueable, SerializesModels;

    private const NAMES = ['digitalocean' => 'DigitalOcean', 'hetzner' => 'Hetzner', 'lightsail' => 'Amazon Lightsail', 'linode' => 'Linode', 'vultr' => 'Vultr'];

    /** @var array<string, string|null> as they were: the rows are deleted */
    protected array $machine;

    protected string $cloud;

    public function __construct(protected User $admin, protected ?User $customer, Server $server, ServerInstance $machine, protected RemovalReason $reason, protected string $error)
    {
        $provider = (string) ($machine->cloudProvider?->provider ?? $server->provider_name);
        $this->cloud = self::cloudName($provider);
        $this->machine = ['server' => $server->name, 'ip' => $server->ip, 'name' => $machine->name, 'number' => $machine->instance_id, 'region' => $machine->region];
    }

    public static function cloudName(string $provider): string
    {
        return self::NAMES[$provider] ?? (Str::ucfirst($provider) ?: 'the cloud company');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your customer's server \"{$this->machine['server']}\" may still be running at {$this->cloud}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.admin.server.machineStillRunning', with: [
            'admin' => $this->admin, 'customer' => $this->customer, 'machine' => $this->machine, 'cloud' => $this->cloud, 'reason' => $this->reason, 'error' => $this->error,
        ]);
    }
}
