<?php

namespace App\Services\Branding;

/**
 * The brand's colour shades: a PHP port of tints.dev's createSwatches (its API refuses servers),
 * so a colour gives the same shades as before. The colour is kept as-is at 500; every other stop
 * keeps its HSLuv hue and saturation, with the lightness spread linearly from 100 (stop 0) through
 * the colour's own lightness (500) to 0 (stop 1000). Keys 50-950, values `#RRGGBB`.
 *
 * HSLuv: the reference implementation (hsluv.org), same constants.
 */
final class ColorPalette
{
    public const STOPS = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    private const VALUE_STOP = 500;

    private const L_MAX = 100.0;

    private const L_MIN = 0.0;

    private const REF_U = 0.19783000664283;

    private const REF_V = 0.46831999493879;

    private const KAPPA = 903.2962962;

    private const EPSILON = 0.0088564516;

    /** XYZ → linear RGB rows. */
    private const M = [
        [3.240969941904521, -1.537383177570093, -0.498610760293],
        [-0.96924363628087, 1.87596750150772, 0.041555057407175],
        [0.055630079696993, -0.20397695888897, 1.056971514242878],
    ];

    /**
     * @param  string  $hex  6 hex digits, with or without '#'
     * @return array<int, string> stop => '#RRGGBB'
     */
    public function forColor(string $hex): array
    {
        $hex = strtoupper(ltrim($hex, '#'));
        [$h, $s, $l] = self::hexToHsluv($hex);

        $palette = [];
        foreach (self::STOPS as $stop) {
            if ($stop === self::VALUE_STOP) {
                $palette[$stop] = '#'.$hex;

                continue;
            }
            // tints.dev: linear between the anchors (0 → lMax, 500 → colour, 1000 → lMin), rounded.
            $lightness = $stop < self::VALUE_STOP
                ? self::L_MAX + ($l - self::L_MAX) * ($stop / self::VALUE_STOP)
                : $l + (self::L_MIN - $l) * (($stop - self::VALUE_STOP) / (1000 - self::VALUE_STOP));
            $lightness = max(0.0, min(100.0, (float) self::jsRound($lightness)));

            $palette[$stop] = self::hsluvToHex($h, max(0.0, min(100.0, $s)), $lightness);
        }

        return $palette;
    }

    /** @return array{0: float, 1: float, 2: float} HSLuv h, s, l */
    private static function hexToHsluv(string $hex): array
    {
        $rgb = array_map(fn (string $pair): float => hexdec($pair) / 255.0, str_split($hex, 2));
        $linear = array_map(fn (float $c): float => $c > 0.04045 ? (($c + 0.055) / 1.055) ** 2.4 : $c / 12.92, $rgb);

        $x = 0.41239079926595 * $linear[0] + 0.35758433938387 * $linear[1] + 0.18048078840183 * $linear[2];
        $y = 0.21263900587151 * $linear[0] + 0.71516867876775 * $linear[1] + 0.072192315360733 * $linear[2];
        $z = 0.019330818715591 * $linear[0] + 0.11919477979462 * $linear[1] + 0.95053215224966 * $linear[2];

        // XYZ → LUV
        $divider = $x + 15 * $y + 3 * $z;
        $varU = $divider != 0 ? 4 * $x / $divider : NAN;
        $varV = $divider != 0 ? 9 * $y / $divider : NAN;
        $L = $y <= self::EPSILON ? $y * self::KAPPA : 116 * ($y ** (1 / 3)) - 16;
        $u = $L == 0 ? 0.0 : 13 * $L * ($varU - self::REF_U);
        $v = $L == 0 ? 0.0 : 13 * $L * ($varV - self::REF_V);

        // LUV → LCh
        $c = sqrt($u * $u + $v * $v);
        $hue = 0.0;
        if ($c >= 0.00000001) {
            $hue = rad2deg(atan2($v, $u));
            if ($hue < 0) {
                $hue += 360;
            }
        }

        // LCh → HSLuv
        if ($L > 99.9999999) {
            return [$hue, 0.0, 100.0];
        }
        if ($L < 0.00000001) {
            return [$hue, 0.0, 0.0];
        }

        return [$hue, $c / self::maxChroma($L, $hue) * 100, $L];
    }

    private static function hsluvToHex(float $h, float $s, float $l): string
    {
        // HSLuv → LCh
        if ($l > 99.9999999) {
            $L = 100.0;
            $c = 0.0;
        } elseif ($l < 0.00000001) {
            $L = 0.0;
            $c = 0.0;
        } else {
            $L = $l;
            $c = self::maxChroma($l, $h) / 100 * $s;
        }

        // LCh → LUV → XYZ
        if ($L == 0) {
            [$x, $y, $z] = [0.0, 0.0, 0.0];
        } else {
            $hrad = deg2rad($h);
            $u = cos($hrad) * $c;
            $v = sin($hrad) * $c;
            $varU = $u / (13 * $L) + self::REF_U;
            $varV = $v / (13 * $L) + self::REF_V;
            $y = $L <= 8 ? $L / self::KAPPA : (($L + 16) / 116) ** 3;
            $x = 0 - 9 * $y * $varU / (($varU - 4) * $varV - $varU * $varV);
            $z = (9 * $y - 15 * $varV * $y - $varV * $x) / (3 * $varV);
        }

        // XYZ → sRGB → hex
        $out = '#';
        foreach (self::M as [$m0, $m1, $m2]) {
            $linear = $m0 * $x + $m1 * $y + $m2 * $z;
            $channel = $linear <= 0.0031308 ? 12.92 * $linear : 1.055 * ($linear ** (1 / 2.4)) - 0.055;
            $byte = max(0, min(255, self::jsRound($channel * 255)));
            $out .= sprintf('%02X', $byte);
        }

        return $out;
    }

    /** HSLuv's max chroma for a lightness and hue (the 6 sRGB gamut bounding lines). */
    private static function maxChroma(float $l, float $h): float
    {
        $sub1 = ($l + 16) ** 3 / 1560896;
        $sub2 = $sub1 > self::EPSILON ? $sub1 : $l / self::KAPPA;
        $hueRad = $h / 360 * M_PI * 2;
        $min = INF;

        foreach (self::M as [$m0, $m1, $m2]) {
            $s1 = $sub2 * (284517 * $m0 - 94839 * $m2);
            $s2 = $sub2 * (838422 * $m2 + 769860 * $m1 + 731718 * $m0);
            $s3 = $sub2 * (632260 * $m2 - 126452 * $m1);

            foreach ([[$s1 / $s3, $s2 * $l / $s3], [$s1 / ($s3 + 126452), ($s2 - 769860) * $l / ($s3 + 126452)]] as [$slope, $intercept]) {
                $d = $intercept / (sin($hueRad) - $slope * cos($hueRad));
                if ($d >= 0) {
                    $min = min($min, $d);
                }
            }
        }

        return $min;
    }

    /** JavaScript's Math.round (half up, towards +∞), which tints.dev and HSLuv use. */
    private static function jsRound(float $value): int
    {
        return (int) floor($value + 0.5);
    }
}
