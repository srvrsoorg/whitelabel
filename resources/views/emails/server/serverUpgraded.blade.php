@component('mail::message')
# Hello {{ $user?->name }},

The upgrade is finished. Your server **{{ \App\Helpers\MailText::inline($server?->name) }}** has its new plan and is running again.

@component('mail::table')
| | |
|:--|:--|
| **IP address** | {{ $server?->ip }} (the same as before) |
@if ($plan)
| **CPU** | {{ $plan->cores }} {{ (int) $plan->cores === 1 ? 'core' : 'cores' }} |
| **RAM** | {{ round($plan->ram / 1024, 1) }} GB |
| **Disk** | {{ $plan->disk }} GB |
@endif
| **Old price** | {{ \App\Helpers\MailText::money($upgrade->old_price) }} per month |
| **New price** | **{{ \App\Helpers\MailText::money($upgrade->new_price) }} per month** |
@endcomponent

**You pay the new price from now on.** It is taken from your credits every hour, as before.

@component('mail::button', ['url' => url('/')])
Open my servers
@endcomponent

If something does not work after the upgrade, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
