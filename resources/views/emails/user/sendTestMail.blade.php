@component('mail::message')
# Hello {{ $user->name }},

This is a test email from {{ config('app.title') }}. You can read it, so your email settings work.
@endcomponent
