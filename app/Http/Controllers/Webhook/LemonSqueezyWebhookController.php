<?php

namespace App\Http\Controllers\Webhook;

use Illuminate\Http\Request;
use App\Models\Billing\Transaction;
use App\Services\Billing\{PaymentCheck, PaymentNotAccepted, Settlement};
use Illuminate\Support\Facades\Log;
use App\Models\Admin\Configuration\Payment as PaymentConfig;
use App\Enums\PaymentGateway as PaymentGatewayEnum;

class LemonSqueezyWebhookController
{
    public function handle(Request $request)
    {
        $paymentConfig = PaymentConfig::where('provider', PaymentGatewayEnum::LEMONSQUEEZY())
            ->where('enabled', true)
            ->first();

        if (!$paymentConfig) {
            return response()->json(['message' => 'Lemonsqueezy not configured.'], 200);
        }

        // Verify HMAC signature
        $signature = $request->header('X-Signature');
        $payload   = $request->getContent();
        $expected  = hash_hmac('sha256', $payload, $paymentConfig->client_secret);

        if (!hash_equals($expected, (string) $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $data      = $request->json()->all();
        $eventName = $data['meta']['event_name'] ?? null;

        if ($eventName !== 'order_created') {
            return response()->json(['message' => 'Event ignored.'], 200);
        }

        $attributes     = $data['data']['attributes'] ?? [];
        $transactionKey = $data['meta']['custom_data']['transaction_key'] ?? null;

        if (!$transactionKey || ($attributes['status'] ?? null) !== 'paid') {
            return response()->json(['message' => 'Order not paid or missing transaction key.'], 200);
        }

        $transaction = Transaction::where('key', $transactionKey)->where('payment_gateway', PaymentGatewayEnum::LEMONSQUEEZY())->first();
        // At least the price: its tax may come on top.
        if ($transaction && (int) ($attributes['total'] ?? 0) < PaymentCheck::cents($transaction)) {
            Log::warning('A LemonSqueezy order was refused: it is less than the transaction.', ['transaction_id' => $transaction->id, 'order' => $data['data']['id'] ?? null]);

            return response()->json(['message' => 'The amount does not match the transaction.'], 200);
        }

        $orderId = (string) ($data['data']['id'] ?? '');
        try {
            $settled = $transaction && $orderId !== '' && app(Settlement::class)->settle($transaction, $orderId);
        } catch (PaymentNotAccepted) {
            $settled = false;
        }

        return response()->json(['message' => $settled ? 'Webhook processed successfully.' : 'Transaction not found or already processed.'], 200);
    }
}
