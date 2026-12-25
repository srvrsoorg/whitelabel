<?php

namespace App\Mail\Server;

use App\Models\Server\ServerUpgrade;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the customer: the server has its bigger plan, and its new price. */
class ServerUpgraded extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected ServerUpgrade $upgrade) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your server \"{$this->upgrade->server?->name}\" has its new plan");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.server.serverUpgraded', with: [
            'upgrade' => $this->upgrade, 'server' => $this->upgrade->server, 'user' => $this->upgrade->server?->user, 'plan' => $this->upgrade->toPlan,
        ]);
    }
}
