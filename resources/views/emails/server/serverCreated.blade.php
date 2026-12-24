@component('mail::message')
# Hello {{ $user->name }},

Your server **{{ $server->name }}** is ready. You can add your websites and databases now.

@component('mail::table')
| | |
|:--|:--|
| **Name** | {{ $server->name }} |
| **IP address** | {{ $server->ip }} |
@endcomponent

@component('mail::button', ['url' => url('/')])
Open my servers
@endcomponent

You don't need a password for the server: log in to {{ config('app.title') }} and open it from your list.

**Your next step:** point the DNS record of your domain to the IP address above.
@endcomponent
