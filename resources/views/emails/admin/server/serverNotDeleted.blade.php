@component('mail::message')
# Hello {{ $admin->name }},

Your customer **{{ \App\Helpers\MailText::inline($customer->name) }}** ({{ $customer->email }}) has not paid, so the customer's server **{{ \App\Helpers\MailText::inline($server->name) }}** had to be deleted. We tried it on two days, but it did not work. We don't try it again.

{{ \App\Helpers\MailText::plain($error) }}

**The customer's server is still running and costs you money.**

@component('mail::table')
| | |
|:--|:--|
| **IP address** | {{ $server->ip }} |
| **Balance now** | {{ \App\Helpers\MailText::money($customer->credits) }} |
@endcomponent

**What you need to do**

1. Check the balance of the customer. If it is paid now, you don't need to do anything.
2. If it is not paid, delete the server in your panel.

@component('mail::button', ['url' => url('/admin/server/'.$server->id.'/details')])
Open server
@endcomponent
@endcomponent
