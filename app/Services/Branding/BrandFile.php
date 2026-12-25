<?php

namespace App\Services\Branding;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A brand picture from Central on this panel's own disk. */
final class BrandFile
{
    /** Central takes up to 2 MB. */
    private const MAX_BYTES = 2 * 1024 * 1024;

    private const ENDINGS = [
        'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/svg+xml' => 'svg',
        'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico',
    ];

    /** @return string|null its new name in that folder; null: this is no picture we take */
    public static function store(string $folder, string $bytes): ?string
    {
        $ending = self::ending($bytes);
        if ($ending === null) {
            return null;
        }
        $name = Str::uuid().'.'.$ending;

        return Storage::disk('public')->put("{$folder}/{$name}", $bytes) ? $name : null;
    }

    /** From what it is, never from what it is called: it is opened on this panel's own address. */
    private static function ending(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        // An SVG without its first line looks like any text.
        if (in_array($type, ['text/plain', 'text/xml', 'text/html', 'application/xml'], true) && preg_match('/\A\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*<svg[\s>]/s', $bytes)) {
            $type = 'image/svg+xml';
        }
        $ending = self::ENDINGS[$type] ?? null;

        // Central cleans them. This is only for the day it does not: an SVG can run scripts.
        return $ending === 'svg' && preg_match('/<script|<foreignobject|<!entity|<!doctype|\son[a-z]+\s*=|(java|vb)script:|data:text/i', $bytes) ? null : $ending;
    }
}
