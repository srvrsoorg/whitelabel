@component('mail::message')
# Hello {{ $customer }},

We are sorry, your server **{{ $name }}** could not be created.

{{ \App\Helpers\MailText::plain($reason) }}

**You were not charged for this server.** You can remove it from your list and try again.

@component('mail::button', ['url' => url('/')])
Open dashboard
@endcomponent

If it does not work again, please open a [support ticket]({{ url('/tickets') }}).
@endcomponent
