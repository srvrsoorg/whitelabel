@component('mail::message')
# Hello {{ $user->name }},

Your credits are now **{{ \App\Helpers\MailText::money($availableCredits) }}**. That is less than the {{ \App\Helpers\MailText::money($user->reminder_minimum_credit) }} you have set for this reminder.

@if ($daysLeft !== null)
With the servers you have today, this is enough for about **{{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }}**.
@endif

@component('mail::button', ['url' => url('/billing/wallet')])
Add credits
@endcomponent

@if (strtoupper((string) $user->getCountryCodeValue()) !== 'IN')
With [auto recharge]({{ url('/billing/auto-recharge') }}), credits are added automatically.
@endif

You can change or stop this reminder in your [wallet]({{ url('/billing/wallet') }}).
@endcomponent
