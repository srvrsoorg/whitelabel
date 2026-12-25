@component('mail::message')
# Hello {{ $user?->name }},

We are sorry, the upgrade of your server **{{ \App\Helpers\MailText::inline($server?->name) }}** ({{ $server?->ip }}) did not work.

**You pay your old price:** {{ \App\Helpers\MailText::money($upgrade->old_price) }} per month.

@if ($runsAgain)
Your server is running with its old plan. You can try the upgrade again later.
@else
**Your server may be offline at the moment.** Our team has been informed.
@endif

@component('mail::button', ['url' => url('/')])
Open my servers
@endcomponent

If you need help, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
