<?php

namespace App\Mail\Server;

use App\Models\Server\ServerUpgrade;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the customer: the upgrade failed. Why is about the reseller's cloud account, so only the administrator hears it. */
class ServerNotUpgraded extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected ServerUpgrade $upgrade, protected bool $runsAgain) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "The upgrade of your server \"{$this->upgrade->server?->name}\" did not work");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.server.serverNotUpgraded', with: [
            'upgrade' => $this->upgrade, 'server' => $this->upgrade->server, 'user' => $this->upgrade->server?->user, 'runsAgain' => $this->runsAgain,
        ]);
    }
}
