@component('mail::message')
# Hello {{ $admin->name }},

The server **{{ \App\Helpers\MailText::inline($machine["server"]) }}** is deleted in your panel, but {{ $cloud }} did not delete the machine. **It may still be running there and cost you money.**

@switch ($reason)
@case (\App\Enums\RemovalReason::UNPAID)
Why it was deleted: the customer has not paid.
@break
@case (\App\Enums\RemovalReason::CREATION_FAILED)
Why it was deleted: creating this server failed.
@break
@case (\App\Enums\RemovalReason::ADMINISTRATOR)
Why it was deleted: an administrator deleted it.
@break
@default
Why it was deleted: the customer deleted it.
@endswitch

**The error from {{ $cloud }}:**

{{ \App\Helpers\MailText::plain($error) }}

@component('mail::table')
| | |
|:--|:--|
@if ($customer)
| **Customer** | {{ \App\Helpers\MailText::inline($customer->name) }} ({{ $customer->email }}) |
| **Balance now** | {{ \App\Helpers\MailText::money($customer->credits) }} |
@endif
| **IP address** | {{ $machine['ip'] ?: '-' }} |
| **Machine** | {{ $machine['name'] }} |
@if ($machine['number'])
| **Machine ID** | {{ $machine['number'] }} |
@endif
| **Location** | {{ $machine['region'] }} |
@endcomponent

**What you need to do**

@if ($reason === \App\Enums\RemovalReason::UNPAID)
1. Check the balance of the customer. If it is paid now, talk to the customer first: the machine still has all the data.
2. If it is not paid, delete the machine in your {{ $cloud }} account.
@else
Please delete the machine in your {{ $cloud }} account.
@endif

@if ($customer)
@component('mail::button', ['url' => url('/admin/users/'.$customer->id)])
Open customer
@endcomponent
@endif
@endcomponent
