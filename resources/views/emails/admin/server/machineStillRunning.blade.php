@component('mail::message')
# Hello {{ $admin->name }},

@if ($customer)
This is about a server of your customer **{{ \App\Helpers\MailText::inline($customer->name) }}** ({{ $customer->email }}).
@else
This is about a server of one of your customers.
@endif

@switch ($reason)
@case (\App\Enums\RemovalReason::UNPAID)
The customer has not paid, so the customer's server **{{ \App\Helpers\MailText::inline($machine["server"]) }}** was deleted in your panel.
@break
@case (\App\Enums\RemovalReason::CREATION_FAILED)
Creating the customer's server **{{ \App\Helpers\MailText::inline($machine["server"]) }}** failed, so it had to be deleted.
@break
@case (\App\Enums\RemovalReason::ADMINISTRATOR)
An administrator deleted the customer's server **{{ \App\Helpers\MailText::inline($machine["server"]) }}** in your panel.
@break
@default
The customer deleted the server **{{ \App\Helpers\MailText::inline($machine["server"]) }}** in your panel.
@endswitch

But {{ $cloud }} did not delete the machine. **It may still be running in your {{ $cloud }} account and cost you money.**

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
