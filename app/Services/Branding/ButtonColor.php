<?php

namespace App\Services\Branding;

/** The brand's colour for a button in an email, with a text colour that can be read on it. */
final class ButtonColor
{
    public const DEFAULT = '#2d3748';

    /** @return array{background: string, text: string} */
    public static function for(?string $hex): array
    {
        $hex = strtolower(ltrim((string) $hex, '#'));
        if (preg_match('/\A[0-9a-f]{3}\z/', $hex)) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        if (! preg_match('/\A[0-9a-f]{6}\z/', $hex)) {
            return ['background' => self::DEFAULT, 'text' => '#ffffff'];
        }

        // WCAG: white needs a contrast of 3 on a big or bold text.
        return ['background' => '#'.$hex, 'text' => 1.05 / (self::luminance($hex) + 0.05) >= 3 ? '#ffffff' : '#1a202c'];
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $part): float {
            $value = hexdec($part) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}
