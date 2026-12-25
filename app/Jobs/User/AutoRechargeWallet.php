<?php

namespace App\Jobs\User;

use App\Services\ActivityLog;
use App\Services\LogLine;
use App\Helpers\MailText;
use App\Enums\PaymentGateway as PaymentGatewayEnum;
use App\Http\Helper;
use App\Services\Billing\PaymentCheck;
use App\Models\Admin\BillingDetail;
use App\Models\Admin\Configuration\Payment as PaymentConfig;
use App\Models\Billing\Transaction;
use App\Models\User;
use App\Models\Admin\Tax;
use App\Mail\Transaction\TransactionSuccessful;
use App\Mail\User\AutoRechargeFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AutoRechargeWallet implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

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
                    'service' => 'Auto recharge wallet credits.',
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

            $payment = $user->stripe()->paymentIntents->create($paymentIntentPayload);

            if (!in_array($payment->status, ['succeeded', 'processing'])) {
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

            $transaction->update([
                'status' => 1,
                'transaction_id' => $payment->id ?? null,
                'payment_link' => null,
                'paid_at' => now(),
            ]);

            // In the database: an hourly charge may have come while Stripe was asked.
            $user->increment('credits', $transaction->base_amount);
            Log::info('Auto recharge credits updated.', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'added_credits' => $transaction->base_amount,
                'current_credits' => $user->credits,
            ]);

            ActivityLog::system($user, 'Transaction', 'Create', LogLine::of('Auto-recharge: payment of :paid received. :credits added to the credits.', ['paid' => MailText::money($transaction->final_amount), 'credits' => MailText::money($transaction->base_amount)]));
            \Mail::to($transaction->user)->queue((new TransactionSuccessful($transaction))->onQueue('default'));

            Log::info('Auto recharge completed successfully.', [
                'user_id' => $user->id,
                'transaction_id' => $transaction->id,
                'gateway' => $transaction->payment_gateway,
                'final_amount' => $transaction->final_amount,
            ]);
        } catch (\Exception $e) {
            report($e);
            if ($transaction) {
                $transaction->update(['status' => 0]);
            }
            $this->sendFailureEmail($this->user, $e->getMessage());
            Log::error('Auto recharge job failed.', [
                'user_id' => $this->user->id,
                'message' => $e->getMessage(),
            ]);
            $this->fail("Auto recharge failed for user ({$this->user->id}): " . $e->getMessage());
        }
    }

    protected function sendFailureEmail(User $user, string $reason): void
    {
        // It is tried every hour: one line a day says enough.
        $line = LogLine::of('Auto-recharge of :amount failed.', ['amount' => MailText::money($user->auto_recharge_amount)]);
        if (! $user->activities()->where('content', (string) $line)->where('created_at', '>', now()->subDay())->exists()) {
            ActivityLog::system($user, 'Transaction', 'Create', $line);
        }
        \Mail::to($user)->queue((new AutoRechargeFailed($user, $reason))->onQueue('default'));
    }
}
