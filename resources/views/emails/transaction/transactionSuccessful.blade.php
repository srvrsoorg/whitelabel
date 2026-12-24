@component('mail::message')
# Hello {{ $transaction->user->name }},

Thank you! We have received your payment, and the credits are in your wallet.

@component('mail::table')
| | |
|:--|:--|
| **Paid** | {{ \App\Helpers\MailText::money($transaction->final_amount) }} |
| **Credits added** | {{ \App\Helpers\MailText::money($transaction->base_amount + $transaction->discount_amount) }} |
@if ($transaction->tax_amount > 0)
| **Tax included** | {{ \App\Helpers\MailText::money($transaction->tax_amount) }} |
@endif
| **Paid with** | {{ $transaction->payment_gateway }} |
| **Invoice number** | {{ $transaction->id }} |
| **Transaction ID** | {{ \App\Helpers\MailText::inline($transaction->transaction_id) }} |
@endcomponent

@component('mail::button', ['url' => url('/billing/transactions/'.$transaction->key)])
View invoice
@endcomponent
@endcomponent
