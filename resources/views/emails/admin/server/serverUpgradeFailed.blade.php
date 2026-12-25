@component('mail::message')
# Hello {{ $admin->name }},

Your customer **{{ \App\Helpers\MailText::inline($customer?->name) }}** ({{ $customer?->email }}) wanted a bigger plan for the server **{{ \App\Helpers\MailText::inline($server?->name) }}**. The upgrade did not work.

**The error from {{ $cloud }}:**

{{ \App\Helpers\MailText::plain($upgrade->error) }}

@component('mail::table')
| | |
|:--|:--|
| **IP address** | {{ $server?->ip }} |
| **Machine** | {{ $server?->serverInstance?->name }} |
| **Old size** | {{ $upgrade->fromPlan?->size_slug ?? '-' }} |
| **New size** | {{ $upgrade->toPlan?->size_slug ?? '-' }} |
| **Price** | {{ \App\Helpers\MailText::money($upgrade->old_price) }} per month, as before |
@endcomponent

@if ($runsAgain)
The customer's server is running. The customer pays the old price.
@else
**The customer's server is not running, or we could not check it.** The customer pays the old price.
@endif

**What you need to do**

1. Check the size of the machine in your {{ $cloud }} account.{{ $runsAgain ? '' : ' If it is off, please turn it on.' }}
2. If the machine already has the new size, you can change the price of this server in your panel.

@component('mail::button', ['url' => url('/admin/server/'.$server?->id.'/details')])
Open server
@endcomponent
@endcomponent
