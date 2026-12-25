<?php

namespace App\Jobs\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Helpers\MailText;
use App\Enums\PaymentGateway as PaymentGatewayEnum;
use App\Http\Helper;
use App\Services\Billing\PaymentCheck;
use App\Services\Billing\Settlement;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\Payment as PaymentConfig;
use App\Models\Billing\Transaction;
use App\Models\User;
use App\Models\Admin\Tax;
use App\Mail\User\AutoRechargeFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;

class AutoRechargeWallet implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const SERVICE = 'Auto recharge wallet credits.';

    protected User $user;

    /**
     * Create a new job instance.
     */
    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // A late queue may hold two of these jobs: the card is charged by one at a time, and the
        // next one sees the new credits.
        $lock = Cache::lock('auto-recharge:' . $this->user->id, 900);
        if (!$lock->get()) {
            return;
        }

        try {
            $this->recharge();
        } finally {
            $lock->release();
        }
    }

    private function recharge(): void
    {
        $transaction = null;
        try {
            $user = $this->user->fresh();
            Log::info('Auto recharge job started.', [
                'user_id' => $this->user->id,
            ]);

            if (!$user || !$user->auto_recharge_enabled) {
                Log::info('Auto recharge job skipped: disabled or missing user.', [
                    'user_id' => $this->user->id,
                ]);
                return;
            }

            if ($user->credits > (float) $user->auto_recharge_minimum_credit) {
                Log::info('Auto recharge job skipped: credits above threshold.', [
                    'user_id' => $user->id,
                    'credits' => $user->credits,
                    'threshold' => $user->auto_recharge_minimum_credit,
                ]);
                return;
            }

            if ($user->auto_recharge_payment_gateway !== PaymentGatewayEnum::STRIPE()) {
                Log::info('Auto recharge job skipped: unsupported gateway.', [
                    'user_id' => $user->id,
                    'gateway' => $user->auto_recharge_payment_gateway,
                ]);
                return;
            }

            $paymentConfig = PaymentConfig::where('provider', PaymentGatewayEnum::STRIPE())
                ->where('enabled', true)
                ->first();
            if (!$paymentConfig) {
                Log::warning('Auto recharge job skipped: Stripe gateway disabled.', [
                    'user_id' => $user->id,
                ]);
                return;
            }

            $user->createOrGetStripeCustomer();
            if ($this->hasOpenPayment($user)) {
                return;
            }
            $defaultPaymentMethod = $user->defaultPaymentMethod();
            if (!$defaultPaymentMethod) {
                $this->sendFailureEmail($user, "No default payment method found. Please save a default card for Stripe auto recharge.");
                Log::warning('Auto recharge skipped due to missing default payment method.', [
                    'user_id' => $user->id
                ]);
                return;
            }
            Log::info('Auto recharge default payment method found.', [
                'user_id' => $user->id,
                'payment_method_id' => $defaultPaymentMethod->id,
            ]);

            $companyBillingDetails = BillingDetail::first();
            $billingDetail = $user->billingDetail;
            $baseAmount = round((float) $user->auto_recharge_amount, 3);

            if (!$billingDetail) {
                $this->sendFailureEmail($user, 'Billing details are required for auto recharge. Please update Billing Details and try again.');
                Log::warning('Auto recharge blocked: missing billing details relationship.', [
                    'user_id' => $user->id,
                ]);
                return;
            }
            Log::info('Auto recharge job amount prepared.', [
                'user_id' => $user->id,
                'base_amount' => $baseAmount,
                'gateway' => PaymentGatewayEnum::STRIPE(),
            ]);

            $taxAmount = 0;
            $taxDetails = [];
            if ($companyBillingDetails && Tax::exists()) {
                $calculatedTaxDetail = Helper::calculateTaxAmount($baseAmount, $user->getCountryCodeValue(), $user->getRegionCodeValue());
                $taxDetails = $calculatedTaxDetail['tax_applied'];
                $taxAmount = $calculatedTaxDetail['tax_amount'];
            }

            $transaction = DB::transaction(function () use ($user, $baseAmount, $taxAmount, $taxDetails, $companyBillingDetails, $billingDetail) {
                return $user->transactions()->create([
                    'service' => self::SERVICE,
                    'base_amount' => $baseAmount,
                    'discount_amount' => 0,
                    'tax_amount' => $taxAmount,
                    'final_amount' => $baseAmount + $taxAmount,
                    'payment_gateway' => PaymentGatewayEnum::STRIPE(),
                    'key' => Helper::generateUniqueToken(32, 'transactions', 'key'),
                    'company_address' => $companyBillingDetails ? [
                        'name' => $companyBillingDetails->name ?? null,
                        'email' => $companyBillingDetails->email ?? null,
                        'address' => $companyBillingDetails->address . ", " . $companyBillingDetails->city . ", " . $companyBillingDetails->region . ", " . $companyBillingDetails->country . ", " . $companyBillingDetails->postal_code,
                    ] : null,
                    'company_tax_numbers' => $companyBillingDetails ? $companyBillingDetails->tax_numbers : null,
                    'tax_details' => $taxDetails,
                    'address' => $billingDetail ? [
                        'name' => $billingDetail->name ?? null,
                        'email' => $billingDetail->email ?? null,
                        'address' => $billingDetail->address . ", " . $billingDetail->city . ", " . $billingDetail->region . ", " . $billingDetail->country . ", " . $billingDetail->postal_code,
                    ] : null,
                    'tax_numbers' => $billingDetail ? $billingDetail->tax_numbers : null,
                    'status' => 2,
                ])->refresh();
            });
            Log::info('Auto recharge pending transaction created.', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'transaction_key' => $transaction->key,
                'final_amount' => $transaction->final_amount,
            ]);

            $currency = Helper::currency()['currency'];
            $finalAmount = PaymentCheck::units($transaction);

            Log::info('Auto recharge Stripe charge initiated.', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'charge_amount_minor' => $finalAmount,
                'currency' => $currency,
            ]);
            $paymentIntentPayload = [
                'amount' => $finalAmount,
                'currency' => $currency,
                'customer' => $user->stripe_id,
                'payment_method' => $defaultPaymentMethod->id,
                'off_session' => true,
                'confirm' => true,
                'description' => 'Auto recharge wallet credits',
                'receipt_email' => $user->email,
                'metadata' => ['transaction_key' => $transaction->key],
                'automatic_payment_methods' => [
                    'enabled' => true,
                    'allow_redirects' => 'never',
                ],
                'shipping' => [
                    'name' => $billingDetail->name ?: $user->name,
                    'address' => [
                        'line1' => $billingDetail->address,
                        'city' => $billingDetail->city,
                        'state' => $billingDetail->region,
                        'postal_code' => $billingDetail->postal_code,
                        'country' => $user->getCountryCodeValue(),
                    ],
                ],
            ];

            $payment = $user->stripe()->paymentIntents->create($paymentIntentPayload, ['idempotency_key' => $transaction->key]);

            if ($payment->status === 'processing') {
                // Not paid yet: the next run looks again.
                return;
            }
            if ($payment->status !== 'succeeded') {
                $transaction->update(['status' => 0]);
                $this->sendFailureEmail($user, "Auto recharge payment failed with status: {$payment->status}.");
                Log::warning('Auto recharge payment intent did not succeed.', [
                    'user_id' => $user->id,
                    'transaction_id' => $transaction->id,
                    'payment_intent_id' => $payment->id ?? null,
                    'payment_status' => $payment->status ?? null,
                ]);
                return;
            }

            app(Settlement::class)->settle($transaction, $payment->id, isAutomatic: true);

            Log::info('Auto recharge completed successfully.', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'gateway' => $transaction->payment_gateway,
                'final_amount' => $transaction->final_amount,
            ]);
        } catch (\Exception $e) {
            report($e);
            if ($e instanceof ApiConnectionException || ($e instanceof ApiErrorException && $e->getHttpStatus() >= 500)) {
                // No clear answer: the money may be taken or not. The transaction stays open, the next run asks Stripe.
                return;
            }
            if ($transaction) {
                app(Settlement::class)->fail($transaction);
                if ((int) $transaction->fresh()->status === 1) {
                    // Paid and added; only something after that went wrong.
                    return;
                }
            }
            $this->sendFailureEmail($this->user, $e->getMessage());
            Log::error('Auto recharge job failed.', [
                'user_id' => $this->user->id,
                'message' => $e->getMessage(),
            ]);
            $this->fail("Auto recharge failed for user ({$this->user->id}): " . $e->getMessage());
        }
    }

    /**
     * A payment from an earlier run whose end nobody saw, e.g. because the connection to Stripe broke:
     * its money becomes credits now, instead of being taken a second time.
     */
    private function hasOpenPayment(User $user): bool
    {
        $isOpen = false;
        $transactions = $user->transactions()->where('service', self::SERVICE)->where('payment_gateway', PaymentGatewayEnum::STRIPE())->where('status', 2)->get();
        foreach ($transactions as $transaction) {
            $payments = $user->stripe()->paymentIntents->all([
                'customer' => $user->stripe_id,
                'created' => ['gte' => Carbon::parse($transaction->getRawOriginal('created_at'))->subMinutes(5)->timestamp],
                'limit' => 100,
            ]);
            $payment = collect($payments->data)->first(fn ($payment) => ($payment->metadata->transaction_key ?? null) === $transaction->key);
            match ($payment->status ?? null) {
                'succeeded' => $isOpen = app(Settlement::class)->settle($transaction, $payment->id, isAutomatic: true) || $isOpen,
                'processing' => $isOpen = true,
                default => app(Settlement::class)->fail($transaction),
            };
        }

        return $isOpen;
    }

    protected function sendFailureEmail(User $user, string $reason): void
    {
        // It is tried every hour: one line and one email a day say enough.
        $line = LogLine::of('Auto-recharge of :amount failed.', ['amount' => MailText::money($user->auto_recharge_amount)]);
        if (! $user->activities()->where('content', (string) $line)->where('created_at', '>', now()->subDay())->exists()) {
            ActivityLog::system($user, 'Transaction', 'Create', $line);
            \Mail::to($user)->queue((new AutoRechargeFailed($user, $reason))->onQueue('default'));
        }
    }
}
