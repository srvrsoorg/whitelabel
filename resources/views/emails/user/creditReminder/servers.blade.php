@component('mail::table')
| Server | IP address | Deleted on |
|:--|:--|:--|
@foreach ($creditReminders as $reminder)
| {{ $reminder->server->name }} | {{ $reminder->server->ip }} | **{{ \App\Helpers\MailText::date($reminder->end_at) }}** |
@endforeach
@endcomponent
