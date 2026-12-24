<?php

namespace App\Mail\User;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** So that the owner of an account notices a password they did not change. */
class PasswordChanged extends Mailable
{
    use Queueable, SerializesModels;

    protected string $changedAt;

    /** @param  string|null  $ip  where it was changed; null: an administrator did it */
    public function __construct(protected User $user, protected ?string $ip = null)
    {
        $this->changedAt = now($user->timezone ?: config('app.timezone'))->format('j F Y, H:i (T)');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your password for '.config('app.title').' was changed');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.user.passwordChanged', with: ['user' => $this->user, 'ip' => $this->ip, 'changedAt' => $this->changedAt]);
    }
}
