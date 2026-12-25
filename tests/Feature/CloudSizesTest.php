<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\Configuration\CloudProviderController;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What the plan page shows; with answers of Linode and Hetzner from December 2026. */
class CloudSizesTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_linode_sizes_that_cannot_be_ordered_there_are_not_shown(): void
    {
        $sizes = [(object) ['id' => 'g6-nanode-1'], (object) ['id' => 'g8-dedicated-4-2'], (object) ['id' => 'g9-new']];
        $names = fn (string|array $answer) => CloudProviderController::linodeSizesIn($sizes, $answer)->pluck('id')->all();
        $list = [['region' => 'in-maa', 'plan' => 'g6-nanode-1', 'available' => true], ['region' => 'in-maa', 'plan' => 'g8-dedicated-4-2', 'available' => false]];

        $this->assertSame(['g6-nanode-1', 'g9-new'], $names(json_encode($list)));
        $this->assertSame(['g6-nanode-1', 'g9-new'], $names(json_encode(['data' => $list])));
        $this->assertCount(3, $names(['error' => true, 'message' => 'x']));
        $this->assertCount(3, $names('not json'));
    }

    public function test_a_hetzner_size_ends_in_one_location_only(): void
    {
        $size = json_decode('{"name":"cpx11","deprecation":null,"locations":[{"name":"fsn1","available":false,"deprecation":{"announced":"2025-10-01T00:00:00Z"}},{"name":"ash","available":true,"deprecation":null}]}');
        $this->assertTrue(CloudProviderController::hetznerEnded($size, 'fsn1'));
        $this->assertFalse(CloudProviderController::hetznerEnded($size, 'ash'));
        $this->assertFalse(CloudProviderController::hetznerEnded((object) ['name' => 'cx1'], 'ash'));
    }

    public function test_a_size_that_is_gone_is_not_sold_any_more(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'administrator']));
        $cloud = CloudProvider::forceCreate(['provider' => 'hetzner', 'access_key' => 'K', 'key' => 'k', 'visible' => true]);
        $size = fn (string $slug) => ['name' => 'Standard', 'slug' => $slug, 'cpu_core' => 1, 'ram_size_in_mb' => 1024, 'disk_size_in_gb' => 20, 'bandwidth' => 1, 'price' => 5, 'amount' => 9, 'is_visible' => true];
        $save = fn (string $region, array $slugs) => $this->postJson("/api/admin/cloud-providers/{$cloud->id}/plans", ['region' => $region, 'plans' => array_map($size, $slugs)])->assertOk();
        $save('fsn1', ['22', '108']);
        $save('ash', ['22']);
        $save('fsn1', ['108']);

        $this->assertSame(['ash 22', 'fsn1 108'], $cloud->plans()->whereVisible(true)->get()->map(fn ($plan) => "{$plan->region} {$plan->size_slug}")->sort()->values()->all());
    }
}
