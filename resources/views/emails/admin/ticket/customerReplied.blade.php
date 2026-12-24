@component('mail::message')
# Hello {{ $admin->name }},

**{{ \App\Helpers\MailText::inline($ticket->user->name) }}** ({{ $ticket->user->email }}) has written a reply on ticket **#{{ $ticket->id }}: {{ \App\Helpers\MailText::inline($ticket->title) }}**.

@if (filled($answer->reply))
{{ \App\Helpers\MailText::plain($answer->reply) }}
@endif

@if ($answer->attachment)
The reply has a picture. You can see it in the ticket.
@endif

@component('mail::button', ['url' => url('/admin/tickets/'.$ticket->id)])
View ticket
@endcomponent
@endcomponent
