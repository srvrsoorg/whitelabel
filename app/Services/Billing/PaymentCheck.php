<?php

namespace App\Services\Billing;

use App\Enums\PaymentGateway;
use App\Http\Helper;
use App\Http\Utilities\Client;
use App\Models\Admin\Configuration\Payment;
use App\Models\Billing\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Razorpay\Api\Api;
use RuntimeException;
use Srmklive\PayPal\Services\PayPal;

/**
 * Asks the payment company whether this transaction was paid. A payment counts for one transaction
 * only: its key went along when the payment was started, and the company's own record must name it,
 * with the same amount. What the customer's browser sends is only where to look.
 */
class PaymentCheck
{
    /**
     * @param  array<string, mixed>  $input  what the browser came back with
     * @return string the payment company's number of the payment
     *
     * @throws PaymentNotAccepted
     */
    public function paid(Transaction $transaction, Payment $config, array $input): string
    {
        return match ($transaction->payment_gateway) {
            PaymentGateway::STRIPE() => $this->stripe($transaction, $this->id($input['session_id'] ?? null)),
            PaymentGateway::PAYPAL() => $this->paypal($transaction, $config, $this->id($input['token'] ?? null), $input['payer_id'] ?? null),
            PaymentGateway::RAZORPAY() => $this->razorpay($transaction, $config, $this->id($input['razorpay_payment_id'] ?? null)),
            PaymentGateway::CASHFREE() => $this->cashfree($transaction, $config),
            PaymentGateway::LEMONSQUEEZY() => $this->lemonSqueezy($transaction, $config),
            default => throw new PaymentNotAccepted('This payment method was not found.'),
        };
    }

    /** What this transaction costs, as a whole number of its payment company. */
    public static function units(Transaction $transaction): int
    {
        return GatewayAmount::units($transaction->final_amount, self::currency(), (string) $transaction->payment_gateway);
    }

    /** The same with a point, for the companies that take it so. */
    public static function decimal(Transaction $transaction): string
    {
        return GatewayAmount::decimal($transaction->final_amount, self::currency(), (string) $transaction->payment_gateway);
    }

    public static function currency(): string
    {
        return (string) Helper::currency()['currency'];
    }

    /** With the reseller's own keys; also used to start the payment. */
    public static function paypalClient(Payment $config): PayPal
    {
        config()->set('paypal.mode', $config->mode);
        config()->set("paypal.$config->mode.client_id", $config->client_id);
        config()->set("paypal.$config->mode.client_secret", $config->client_secret);
        $client = app(PayPal::class);
        $client->setApiCredentials(config('paypal'));
        $client->getAccessToken();

        return $client;
    }

    private function stripe(Transaction $transaction, string $id): string
    {
        $session = $transaction->user->stripe()->checkout->sessions->retrieve($id);

        $this->belongs($transaction, $session->client_reference_id ?? null, (int) ($session->amount_total ?? -1) === self::units($transaction), $session->currency ?? null);
        if (($session->status ?? null) !== 'complete') {
            throw PaymentNotAccepted::unpaid();
        }
        // Complete but not paid: a bank transfer that is still on its way.
        if (($session->payment_status ?? null) !== 'paid') {
            throw PaymentNotAccepted::pending();
        }

        return $session->id;
    }

    private function paypal(Transaction $transaction, Payment $config, string $id, mixed $payer): string
    {
        if (! $payer) {
            throw PaymentNotAccepted::unpaid();
        }

        $client = self::paypalClient($config);
        $order = $client->showOrderDetails($id);
        $this->paypalOrderBelongs($transaction, $order);
        if (($order['status'] ?? null) === 'APPROVED') {
            $client->capturePaymentOrder($id);
            // Its own record after that, not only the answer to the capture.
            $order = self::paypalClient($config)->showOrderDetails($id);
            $this->paypalOrderBelongs($transaction, $order);
        }

        if (($order['status'] ?? null) !== 'COMPLETED') {
            throw PaymentNotAccepted::unpaid();
        }

        return match ($order['purchase_units'][0]['payments']['captures'][0]['status'] ?? null) {
            'COMPLETED' => $id,
            'PENDING' => throw PaymentNotAccepted::pending(),
            default => throw PaymentNotAccepted::unpaid(),
        };
    }

    private function paypalOrderBelongs(Transaction $transaction, mixed $order): void
    {
        if (! is_array($order) || isset($order['error'])) {
            throw new RuntimeException('PayPal did not show the order.');
        }

        $unit = $order['purchase_units'][0] ?? [];
        $value = $unit['amount']['value'] ?? null;
        $this->belongs($transaction, $unit['custom_id'] ?? null, $this->sameDecimal($transaction, $value), $unit['amount']['currency_code'] ?? null);
    }

    private function razorpay(Transaction $transaction, Payment $config, string $id): string
    {
        $api = new Api($config->client_id, $config->client_secret);
        $payment = $api->payment->fetch($id);
        if (empty($payment['order_id'])) {
            throw PaymentNotAccepted::notThisTransaction();
        }

        // The notes of the order: those of the payment can be set in the browser.
        $order = $api->order->fetch($payment['order_id']);
        $this->belongs($transaction, $order['notes']['transaction_key'] ?? null, (int) ($order['amount'] ?? -1) === self::units($transaction), $order['currency'] ?? null);
        if ($payment['status'] !== 'captured' || (int) $payment['amount'] < self::units($transaction)) {
            throw PaymentNotAccepted::notCaptured();
        }

        return $payment['id'];
    }

    /** The link was made for this transaction: its number is the key. */
    private function cashfree(Transaction $transaction, Payment $config): string
    {
        $answer = Client::cashfree("links/{$transaction->key}", 'GET', $config->client_id, $config->client_secret, $config->mode);
        if (is_array($answer)) {
            throw new PaymentNotAccepted((string) ($answer['message'] ?? 'Something went wrong. Please try again.'), false, 500);
        }

        $link = json_decode($answer, true) ?: [];
        if (($link['link_status'] ?? null) !== 'PAID') {
            throw PaymentNotAccepted::unpaid();
        }

        $this->belongs($transaction, $link['link_id'] ?? null, $this->sameDecimal($transaction, $link['link_amount'] ?? null), $link['link_currency'] ?? null);

        return (string) $link['cf_link_id'];
    }

    /** Its webhook names the order and settles; this is only for a browser that asks. */
    private function lemonSqueezy(Transaction $transaction, Payment $config): string
    {
        if (! $transaction->transaction_id) {
            throw new PaymentNotAccepted('Payment is still processing, please wait.', false, 202);
        }

        $answer = Http::withToken($config->client_id)->withHeaders(['Accept' => 'application/vnd.api+json'])
            ->get("https://api.lemonsqueezy.com/v1/orders/{$transaction->transaction_id}");
        if (! $answer->successful()) {
            throw new PaymentNotAccepted('Could not verify payment with LemonSqueezy.', false, 500);
        }
        if ($answer->json('data.attributes.status') !== 'paid' || (int) $answer->json('data.attributes.total') < self::units($transaction)) {
            throw PaymentNotAccepted::unpaid();
        }

        return $transaction->transaction_id;
    }

    private function belongs(Transaction $transaction, mixed $key, bool $sameAmount, mixed $currency): void
    {
        $same = is_string($key) && hash_equals($transaction->key, $key)
            && $sameAmount
            && strcasecmp((string) $currency, self::currency()) === 0;

        if (! $same) {
            Log::warning('A payment was refused: it does not belong to the transaction.', [
                'transaction_id' => $transaction->id, 'expected' => $transaction->final_amount.' '.self::currency(), 'same_key' => $key === $transaction->key, 'same_amount' => $sameAmount, 'currency' => $currency,
            ]);
            throw PaymentNotAccepted::notThisTransaction();
        }
    }

    private function sameDecimal(Transaction $transaction, mixed $value): bool
    {
        return is_numeric($value) && abs((float) $value - (float) self::decimal($transaction)) < 0.001;
    }

    /** It becomes part of an address at the payment company. */
    private function id(mixed $id): string
    {
        if ($id === null || $id === '') {
            throw PaymentNotAccepted::unpaid();
        }
        if (! is_string($id) || ! preg_match('/\A[A-Za-z0-9_-]{1,255}\z/', $id)) {
            throw PaymentNotAccepted::notThisTransaction();
        }

        return $id;
    }
}
