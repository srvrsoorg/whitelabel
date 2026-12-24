@component('mail::message')
# Hello {{ $user->name }},

You asked for a new password. Please click the button to choose one:

@component('mail::button', ['url' => url('/reset-password/'.$token)])
Choose a new password
@endcomponent

The link works for 60 minutes and only once.

If you did not ask for this, you can ignore this email. Your password stays the same.

<x-slot:subcopy>
If the button does not work, copy this address into your browser: [{{ url('/reset-password/'.$token) }}]({{ url('/reset-password/'.$token) }})
</x-slot:subcopy>
@endcomponent
