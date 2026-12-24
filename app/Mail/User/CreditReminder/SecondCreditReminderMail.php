<?php

namespace App\Mail\User\CreditReminder;

use App\Helpers\MailText;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

/** The time to pay is over: the servers are deleted next. */
class SecondCreditReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(protected User $user) {}

    /** Paid or removed since it was queued: there is nothing to remind of. */
    public function send($mailer)
    {
        return $this->reminders()->isEmpty() ? null : parent::send($mailer);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your servers will be deleted on '.MailText::date($this->reminders()->min('end_at') ?? now()));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.user.creditReminder.SecondCreditReminderMail', with: [
            'user' => $this->user,
            'creditReminders' => $this->reminders(),
        ]);
    }

    private function reminders(): Collection
    {
        return $this->user->creditReminders()->whereHas('server')->with('server')->orderBy('end_at')->get();
    }
}
