<?php

namespace App\Services\Billing;

use RuntimeException;

/** The message is for the customer. */
class PaymentNotAccepted extends RuntimeException
{
    /** Nothing was paid: the transaction is over. Otherwise it stays open. */
    public function __construct(string $message, public readonly bool $failed = false, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function unpaid(): self
    {
        return new self('The payment was not completed. You can try again.', true, 500);
    }

    /** The bank may have reserved the money already. */
    public static function notCaptured(): self
    {
        return new self('The payment failed. If your bank already took the money, it will be refunded within 7 business days.', true, 500);
    }

    public static function pending(): self
    {
        return new self('Your payment is still being processed. Please check again in a few minutes.', false, 202);
    }

    public static function notThisTransaction(): self
    {
        return new self('This payment does not belong to this transaction. Please contact support.');
    }
}
