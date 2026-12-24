<?php

namespace App\Mail\Server;

use App\Models\Server\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Names, not the model: the customer may remove the failed server before the queue gets here. */
class ServerCreationFailed extends Mailable
{
    use Queueable, SerializesModels;

    protected string $customer;

    protected string $serverName;

    public function __construct(Server $server, protected string $reason)
    {
        $this->customer = $server->user->name;
        $this->serverName = $server->name;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your server \"{$this->serverName}\" could not be created");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.server.serverCreationFailed', with: ['customer' => $this->customer, 'name' => $this->serverName, 'reason' => $this->reason]);
    }
}
