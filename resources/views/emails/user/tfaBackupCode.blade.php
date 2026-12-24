@component('mail::message')
# Hello {{ $userName }},

Here are your backup codes for {{ config('app.title') }}. With one of them you can log in when you don't have your phone or can't read your emails.

@component('mail::table')
| Code | |
|:--|:--|
@foreach ($backupCodes as $backupCode)
| **{{ $backupCode->backup_code }}** | {{ $backupCode->used ? 'Already used' : 'Not used yet' }} |
@endforeach
@endcomponent

Each code works only once. Please keep them in a safe place and don't give them to anyone.
@endcomponent
