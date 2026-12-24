@component('mail::message')
# Hello {{ $user->name }},

We could not add credits to your account automatically. This is the reason:

{{ \App\Helpers\MailText::plain($reason) }}

Your credits are **{{ \App\Helpers\MailText::money($user->credits) }}**. Please check your card and your auto recharge settings, or add credits yourself, so that your servers go on without a break.

@component('mail::button', ['url' => url('/billing/auto-recharge')])
Check auto recharge
@endcomponent

If you have a question, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
