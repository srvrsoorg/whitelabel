@component('mail::message')
# Hello {{ $user->name }},

Welcome to {{ config('app.title') }}! Please confirm your email address, so that you can create your first server:

@component('mail::button', ['url' => url('/verify/'.$verificationToken)])
Confirm email address
@endcomponent

If you did not sign up, you can ignore this email.

<x-slot:subcopy>
If the button does not work, copy this address into your browser: [{{ url('/verify/'.$verificationToken) }}]({{ url('/verify/'.$verificationToken) }})
</x-slot:subcopy>
@endcomponent
