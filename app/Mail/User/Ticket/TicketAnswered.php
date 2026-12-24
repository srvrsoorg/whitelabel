<?php

namespace App\Mail\User\Ticket;

use App\Models\Reply;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** To the customer: support has answered. */
class TicketAnswered extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected Reply $answer) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "New answer to your ticket #{$this->answer->ticket_id}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.user.ticket.ticketAnswered', with: ['answer' => $this->answer, 'ticket' => $this->answer->ticket]);
    }
}
