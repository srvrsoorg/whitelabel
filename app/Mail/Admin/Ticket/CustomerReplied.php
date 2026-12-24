<?php

namespace App\Mail\Admin\Ticket;

use App\Models\Reply;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the administrator: the customer wrote again in a ticket. */
class CustomerReplied extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected User $admin, protected Reply $answer) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "New reply on ticket #{$this->answer->ticket_id}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.admin.ticket.customerReplied', with: ['admin' => $this->admin, 'answer' => $this->answer, 'ticket' => $this->answer->ticket]);
    }
}
