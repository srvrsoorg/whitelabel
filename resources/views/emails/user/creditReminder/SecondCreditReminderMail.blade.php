@component('mail::message')
# Hello {{ $user->name }},

Your balance is still **{{ \App\Helpers\MailText::money($user->credits) }}**, and the time to pay is over.

**If you don't add credits, these servers and everything on them will be deleted. They cannot be restored.**

@include('emails.user.creditReminder.servers')

To keep them, your balance must be above {{ \App\Helpers\MailText::money(0) }} before that day:

@component('mail::button', ['url' => url('/billing/wallet')])
Add credits now
@endcomponent

If you have already paid, please ignore this email. If you have a question, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
