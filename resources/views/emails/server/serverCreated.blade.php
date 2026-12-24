@component('mail::message')
Dear {{ $user->name }},

Your new server on {{ config('app.title') }} is ready for hosting applications and databases.

@component('mail::table')
| **Detail**              | **Information**                      |
|:------------------------|:-------------------------------------|
| **Server Name**         | {{ $server->name }}                  |
| **Server IP**           | {{ $server->ip }}                    |
@endcomponent

You don't need a password: sign in to {{ config('app.title') }} and open the server from your dashboard.

@component('mail::button', ['url' => config('app.url')])
Open dashboard
@endcomponent

If you have any questions, please contact us.

Thank you for choosing {{ config('app.title') }}.
@endcomponent
