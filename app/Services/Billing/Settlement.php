<?php

namespace App\Services\Billing;

use App\Helpers\MailText;
use App\Mail\Transaction\TransactionSuccessful;
use App\Models\Billing\PromoCode;
use App\Models\Billing\Transaction;
use App\Services\ActivityLog;
use App\Services\LogLine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** The only place where a paid transaction becomes credits: once, whoever asks and how often. */
class Settlement
{
    /** 0 failed (a payment can still arrive), 1 paid, 2 open, 3 refunded. */
    private const CAN_BE_PAID = [0, 2];

    /** @return bool false when it was settled before, or cannot be any more */
    public function settle(Transaction $transaction, string $paymentId, bool $isAutomatic = false): bool
    {
        $settled = DB::transaction(function () use ($transaction, $paymentId) {
            $row = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $row || ! in_array((int) $row->status, self::CAN_BE_PAID, true)) {
                return false;
            }
            if (Transaction::where('payment_gateway', $row->payment_gateway)->where('transaction_id', $paymentId)->whereKeyNot($row->id)->exists()) {
                throw PaymentNotAccepted::notThisTransaction();
            }

            $row->update(['status' => 1, 'payment_link' => null, 'transaction_id' => $paymentId, 'paid_at' => now()]);

            // In the database, so that an hourly charge at the same moment is not lost.
            $user = $row->user;
            $user->increment('credits', $row->base_amount + $row->discount_amount);
            if ($user->refresh()->credits > 0) {
                $user->creditReminders()->delete();
            }

            if ($row->promo_code_id) {
                $user->transactions()->where('promo_code_id', $row->promo_code_id)->whereNotIn('status', [1, 3])->update(['status' => 0]);
                $this->countPromoCode($row->promo_code_id);
            }

            return true;
        });

        if ($settled) {
            $transaction->refresh();
            Mail::to($transaction->user)->queue((new TransactionSuccessful($transaction))->onQueue('default'));
            $text = LogLine::of($isAutomatic ? 'Auto-recharge: payment of :paid received. :credits added to the credits.' : 'Payment of :paid received. :credits added to the credits.', ['paid' => MailText::money($transaction->final_amount), 'credits' => MailText::money($transaction->base_amount + $transaction->discount_amount)]);
            // The payment company may tell it before the customer comes back.
            Auth::id() === $transaction->user_id
                ? ActivityLog::customer($transaction->user, 'Transaction', 'Create', $text)
                : ActivityLog::system($transaction->user, 'Transaction', 'Create', $text);
        }

        return $settled;
    }

    /** Nothing was paid. Unless it was in the meantime. */
    public function fail(Transaction $transaction): void
    {
        DB::transaction(function () use ($transaction) {
            $row = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if ($row && (int) $row->status === 2) {
                $row->update(['status' => 0]);
            }
        });
    }

    private function countPromoCode(int $id): void
    {
        $code = PromoCode::whereKey($id)->lockForUpdate()->first();
        if (! $code) {
            return;
        }

        $code->usage++;
        if ($code->usable && $code->usable <= $code->usage) {
            $code->expires_at = now();
        }
        $code->save();
    }
}
