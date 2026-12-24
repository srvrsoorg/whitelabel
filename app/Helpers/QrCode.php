<?php

namespace App\Helpers;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    public static function svg(string $content, int $size): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd)))->writeString($content);
    }
}
