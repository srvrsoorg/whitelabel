@component('mail::message')
# Hello {{ $user->name }},

Your balance was not paid in time, so we have deleted {{ count($serverData) === 1 ? 'this server' : 'these servers' }} with all data:

@component('mail::table')
| Server | IP address |
|:--|:--|
@foreach ($serverData as $server)
| {{ $server['name'] }} | {{ $server['ip'] }} |
@endforeach
@endcomponent

We wrote to you before that day. {{ count($serverData) === 1 ? 'The server' : 'The servers' }} cannot be restored.

Your account is still there. Its balance is **{{ \App\Helpers\MailText::money($user->credits) }}**. When it is paid, you can create new servers.

@component('mail::button', ['url' => url('/billing/wallet')])
Open wallet
@endcomponent

If you have a question, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
