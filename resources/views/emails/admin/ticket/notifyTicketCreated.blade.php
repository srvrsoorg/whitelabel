@component('mail::message')
# Hello {{ $adminUser->name }},

**{{ \App\Helpers\MailText::inline($ticket->user?->name) }}** ({{ $ticket->user?->email }}) has opened ticket **#{{ $ticket->id }}: {{ \App\Helpers\MailText::inline($ticket->title) }}**.

**Department:** {{ \App\Helpers\MailText::inline(ucfirst((string) $ticket->department)) }}

{{ \App\Helpers\MailText::plain($ticket->replies->first()?->reply) }}

@component('mail::button', ['url' => url('/admin/tickets/'.$ticket->id)])
View ticket
@endcomponent
@endcomponent
