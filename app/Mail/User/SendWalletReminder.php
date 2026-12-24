<?php

namespace App\Mail\User;

use App\Helpers\MailText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use App\Models\User;
use App\Services\Billing\CreditsLeft;

class SendWalletReminder extends Mailable
{
    use Queueable, SerializesModels;
    protected $user;
    protected $availableCredits;
    /**
     * Create a new message instance.
     */
    public function __construct(User $user, $availableCredits)
    {
        $this->user = $user;
        $this->availableCredits = $availableCredits;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your credits are low: '.MailText::money($this->availableCredits),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'emails.user.sendWalletReminder',
            with: [
                'user' => $this->user,
                'availableCredits' => $this->availableCredits,
                'daysLeft' => app(CreditsLeft::class)->days($this->user),
            ]
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
