@component('mail::message')
# Hello {{ $user->name }},

Your balance is **{{ \App\Helpers\MailText::money($user->credits) }}**. Please add credits by **{{ $payBy }}**, so that your balance is above {{ \App\Helpers\MailText::money(0) }} again.

@component('mail::button', ['url' => url('/billing/wallet')])
Add credits
@endcomponent

Your servers are still running. If the balance is not paid, they are deleted on the day you see here:

@include('emails.user.creditReminder.servers')

@if (strtoupper((string) $user->getCountryCodeValue()) !== 'IN')
With [auto recharge]({{ url('/billing/auto-recharge') }}), credits are added automatically and this does not happen again.
@endif

If you have already paid, please ignore this email. If you have a question, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
