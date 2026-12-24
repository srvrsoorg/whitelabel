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

/** The balance is used up: please pay. The servers still run. */
class CreditReminder extends Mailable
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
        return new Envelope(subject: 'Please add credits: your balance is '.MailText::money($this->user->credits));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.user.creditReminder.creditReminder', with: [
            'user' => $this->user,
            'creditReminders' => $this->reminders(),
            'payBy' => MailText::date($this->reminders()->min('due_at')),
        ]);
    }

    private function reminders(): Collection
    {
        return $this->user->creditReminders()->whereHas('server')->with('server')->orderBy('end_at')->get();
    }
}
