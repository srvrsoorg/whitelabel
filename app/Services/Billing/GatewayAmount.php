<?php

namespace App\Services\Billing;

use App\Enums\PaymentGateway;
use App\Helpers\Currency;

/** An amount the way each payment company wants it: 10 dollars are 1000 for Stripe, but 10 yen are 10. */
class GatewayAmount
{
    /**
     * Digits after the point in the whole numbers they take; every other currency has two.
     *
     * Stripe: docs.stripe.com/currencies. It wants ISK and UGX with two digits, though they have no cents.
     * Razorpay: razorpay.com/docs/payments/international-payments, column "Exponent".
     */
    private const DIGITS = [
        'Stripe' => [
            0 => ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'],
            3 => ['BHD', 'JOD', 'KWD', 'OMR', 'TND'],
        ],
        'Razorpay' => [
            0 => ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'],
            3 => ['BHD', 'IQD', 'JOD', 'KWD', 'OMR', 'TND'],
        ],
    ];

    /** PayPal refuses an amount with a point for these. */
    private const PAYPAL_WHOLE = ['HUF', 'JPY', 'TWD'];

    /** As a whole number, for Stripe and Razorpay; LemonSqueezy always counts in hundredths. */
    public static function units(float|string $amount, string $currency, string $gateway): int
    {
        $currency = strtoupper($currency);
        $digits = 2;
        foreach (self::DIGITS[$gateway] ?? [] as $number => $currencies) {
            if (in_array($currency, $currencies, true)) {
                $digits = $number;
            }
        }

        // First as the panel shows it: no parts of a yen.
        $units = (int) round((float) Currency::formatAmount($amount, $currency) * 10 ** $digits);

        // Card companies take three digits only when the last one is 0.
        return $digits === 3 ? (int) round($units, -1) : $units;
    }

    /** With a point, for PayPal and Cashfree. */
    public static function decimal(float|string $amount, string $currency, string $gateway): string
    {
        $shown = Currency::formatAmount($amount, $currency);
        if ($gateway === PaymentGateway::PAYPAL()) {
            return number_format((float) $shown, in_array(strtoupper($currency), self::PAYPAL_WHOLE, true) ? 0 : 2, '.', '');
        }

        // Cashfree takes up to two digits.
        return number_format((float) $shown, min(2, Currency::findDecimalDigits($currency)), '.', '');
    }
}
