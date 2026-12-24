@component('mail::message')
# Hello {{ $user->name }},

Here is your code to log in to {{ config('app.title') }}:

<div style="font-size: 30px; font-weight: bold; letter-spacing: 6px; text-align: center; color: #1a202c; background-color: #edf2f7; border-radius: 6px; padding: 16px; margin: 20px 0;">{{ $twoFa->token }}</div>

It works for {{ $minutes }} {{ $minutes === 1 ? 'minute' : 'minutes' }} and only once. Please don't give it to anyone. We never ask for it.

@component('mail::table')
| | |
|:--|:--|
| **IP address** | {{ \App\Helpers\MailText::inline($ip) }} |
| **Browser** | {{ \App\Helpers\MailText::inline($userAgent) }} |
@endcomponent

**If this was not you**, somebody knows your password. Please [set a new one]({{ url('/forgot-password') }}) right away.
@endcomponent
