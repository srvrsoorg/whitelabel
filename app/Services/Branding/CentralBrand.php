<?php

namespace App\Services\Branding;

use App\Models\Admin\SiteSetting;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use Illuminate\Support\Facades\Storage;

/**
 * Copies the reseller's Whitelabel from ServerAvatar into this panel: once when the panel is set up,
 * and again when an administrator asks for it. What the reseller changes here in between stays.
 */
class CentralBrand
{
    /** Its name there => our column, and the folder of its pictures. */
    private const IMAGES = ['logo' => 'logo', 'logo_dark' => 'logo_dark', 'icon' => 'icon', 'icon_dark' => 'icon_dark', 'favicon' => 'favicon'];

    /** A dark picture belongs to the light one: without a new one the old one would be another brand's. */
    private const DARK_OF = ['logo' => 'logo_dark', 'icon' => 'icon_dark'];

    public function __construct(private readonly CentralApi $api, private readonly ColorPalette $palette) {}

    /**
     * @return array<int, string>|null the pictures that could not be copied; null: there is no Whitelabel
     *
     * @throws CentralException nothing was changed
     */
    public function copyTo(SiteSetting $settings): ?array
    {
        $brand = $this->api->branding();
        if ($brand === null) {
            return null;
        }

        $new = [];
        $missing = [];
        foreach (array_intersect(array_keys(self::IMAGES), $brand['images']) as $image) {
            $bytes = $this->api->brandingImage($image);
            $name = $bytes === null ? null : BrandFile::store(self::IMAGES[$image], $bytes);
            $name === null ? $missing[] = $image : $new[self::IMAGES[$image]] = $name;
        }
        foreach (self::DARK_OF as $light => $dark) {
            if (isset($new[$light])) {
                $new += [$dark => null];
            }
        }

        $old = $settings->only(array_keys($new));
        $settings->fill($new + array_filter(['app_name' => $brand['name'], 'tag_line' => $brand['tag_line']], fn (?string $text) => filled($text)));
        if ($brand['color'] !== null) {
            $settings->fill(['color_code' => $brand['color'], 'color_palette' => $this->palette->forColor($brand['color'])]);
        }
        $settings->save();

        // Only now: until here the panel still showed them.
        foreach (array_filter($old) as $column => $file) {
            Storage::disk('public')->delete($column.'/'.basename($file));
        }

        return $missing;
    }
}
