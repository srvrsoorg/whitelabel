@component('mail::message')
# Hello {{ $user->name }},

@if ($ip === null)
An administrator of {{ config('app.title') }} has set a new password for your account on {{ $changedAt }}.

If you did not ask for this, please contact us.
@else
The password of your account was changed on {{ $changedAt }}, from the IP address {{ $ip }}. All other devices have been logged out.

If it was you, you don't need to do anything.

**If it was not you**, please set a new password right away:

@component('mail::button', ['url' => url('/forgot-password')])
Set a new password
@endcomponent
@endif
@endcomponent
