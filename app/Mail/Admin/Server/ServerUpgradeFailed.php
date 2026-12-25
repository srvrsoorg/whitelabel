<?php

namespace App\Mail\Admin\Server;

use App\Models\Server\ServerUpgrade;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the administrator: a customer's server could not be moved to a bigger plan. */
class ServerUpgradeFailed extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected User $admin, protected ServerUpgrade $upgrade, protected bool $runsAgain) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "The upgrade of your customer's server \"{$this->upgrade->server?->name}\" failed");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.admin.server.serverUpgradeFailed', with: [
            'admin' => $this->admin, 'server' => $this->upgrade->server, 'customer' => $this->upgrade->server?->user,
            'upgrade' => $this->upgrade, 'runsAgain' => $this->runsAgain,
            'cloud' => MachineStillRunning::cloudName((string) $this->upgrade->server?->provider_name),
        ]);
    }
}
