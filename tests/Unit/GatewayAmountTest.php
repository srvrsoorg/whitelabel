<?php

namespace Tests\Unit;

use App\Helpers\Currency;
use App\Services\Billing\GatewayAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GatewayAmountTest extends TestCase
{
    #[DataProvider('wholeNumbers')]
    public function test_whole_numbers(string $gateway, string $currency, string $amount, int $units): void
    {
        $this->assertSame($units, GatewayAmount::units($amount, $currency, $gateway));
    }

    public static function wholeNumbers(): array
    {
        return [
            ['Stripe', 'USD', '19.990', 1999], ['Razorpay', 'INR', '1180.500', 118050],
            ['Stripe', 'usd', '10.000', 1000],
            ['Stripe', 'JPY', '1000.000', 1000], ['Razorpay', 'JPY', '1000.000', 1000],
            ['Stripe', 'JPY', '1000.400', 1000],
            // The panel shows no cents for these two, Stripe wants them all the same.
            ['Stripe', 'HUF', '500.000', 50000], ['Stripe', 'PKR', '500.000', 50000],
            // One currency, two rules.
            ['Stripe', 'UGX', '500.000', 50000], ['Razorpay', 'UGX', '500.000', 500],
            ['Stripe', 'ISK', '500.000', 50000], ['Razorpay', 'ISK', '500.000', 500],
            // Three digits, the last one 0.
            ['Stripe', 'KWD', '10.500', 10500], ['Razorpay', 'KWD', '99.991', 99990],
            ['Lemonsqueezy', 'USD', '19.990', 1999],
        ];
    }

    public function test_with_a_point(): void
    {
        $this->assertSame('19.99', GatewayAmount::decimal('19.990', 'USD', 'Paypal'));
        $this->assertSame('1000', GatewayAmount::decimal('1000.000', 'JPY', 'Paypal'));
        $this->assertSame('501', GatewayAmount::decimal('500.600', 'TWD', 'Paypal'));
        $this->assertSame('1180.50', GatewayAmount::decimal('1180.500', 'INR', 'Cashfree'));
    }

    /** Nobody pays more than a rounding away from what the panel shows, in any currency it offers. */
    public function test_every_currency_of_the_panel_is_close_to_what_it_shows(): void
    {
        foreach (array_keys(Currency::all()) as $currency) {
            $this->assertEqualsWithDelta(1234.56, (float) GatewayAmount::decimal('1234.560', $currency, 'Paypal'), 0.5, $currency);
            foreach (['Stripe', 'Razorpay'] as $gateway) {
                $this->assertContains((int) round(GatewayAmount::units('1000.000', $currency, $gateway) / 1000), [1, 100, 1000], "$gateway $currency");
            }
        }
    }
}
