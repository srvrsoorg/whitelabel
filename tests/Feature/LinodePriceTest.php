<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Configuration\CloudProviderController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Answers of Linode from December 2026. */
class LinodePriceTest extends TestCase
{
    private const SHARED = '{"price":{"hourly":0.0075,"monthly":5.0},"region_prices":[{"id":"id-cgk","hourly":0.009,"monthly":6.0}]}';

    private const HOURLY = '{"price":{"hourly":0.07,"monthly":null},"region_prices":[{"id":"id-cgk","hourly":0.084,"monthly":null}]}';

    /** @return array<string, array{string, string, float}> */
    public static function sizes(): array
    {
        return [
            'normal' => [self::SHARED, 'in-maa', 5.0],
            'dearer location' => [self::SHARED, 'id-cgk', 6.0],
            'only by the hour' => [self::HOURLY, 'in-maa', 51.1],
            'only by the hour, dearer' => [self::HOURLY, 'id-cgk', 61.32],
        ];
    }

    #[DataProvider('sizes')]
    public function test_the_price_of_a_month(string $size, string $region, float $price): void
    {
        $this->assertSame($price, CloudProviderController::linodePrice(json_decode($size), $region));
    }
}
