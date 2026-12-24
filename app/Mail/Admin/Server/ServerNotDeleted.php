<?php

namespace App\Mail\Admin\Server;

use App\Models\Server\Server;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the administrator: an unpaid server could not be deleted on two days. It is still in the panel. */
class ServerNotDeleted extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected User $admin, protected User $customer, protected Server $server, protected string $error) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your customer's unpaid server \"{$this->server->name}\" could not be deleted");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.admin.server.serverNotDeleted', with: ['admin' => $this->admin, 'customer' => $this->customer, 'server' => $this->server, 'error' => $this->error]);
    }
}
