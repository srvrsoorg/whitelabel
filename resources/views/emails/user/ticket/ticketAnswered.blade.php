@component('mail::message')
# Hello {{ $ticket->user->name }},

Our support team has answered your ticket **#{{ $ticket->id }}: {{ \App\Helpers\MailText::inline($ticket->title) }}**.

@if (filled($answer->reply))
{{ \App\Helpers\MailText::plain($answer->reply) }}
@endif

@if ($answer->attachment)
The answer has a picture. You can see it in the ticket.
@endif

@component('mail::button', ['url' => url('/tickets/'.$ticket->id)])
View ticket
@endcomponent

Please answer in the ticket, not to this email.
@endcomponent
