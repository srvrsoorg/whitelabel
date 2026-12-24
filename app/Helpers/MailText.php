<?php

namespace App\Helpers;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

class MailText
{
    /**
     * What a person wrote, in a Markdown email: with its line breaks and nothing else. On one line in
     * its own block, so that Markdown makes no links, images or headings of it.
     */
    public static function plain(?string $text): HtmlString
    {
        $lines = preg_replace('/\R/u', "<br>\n", e(Str::limit(trim((string) $text), 3000)));

        return new HtmlString('<div style="border-left: 3px solid #d1d5db; padding-left: 12px; margin: 16px 0;">'.$lines.'</div>');
    }

    /** The same inside a sentence or a table. */
    public static function inline(?string $text): HtmlString
    {
        $line = preg_replace('/\s+/u', ' ', Str::limit(trim((string) $text), 200));

        return new HtmlString(e(preg_replace('/([\\\\`*_\[\]()!|~])/', '\\\\$1', (string) $line)));
    }

    public static function money(float|string|null $amount): string
    {
        return (string) Number::currency((float) $amount, (string) config('currency.default', 'USD'), config('currency.locale') ?: 'en-US');
    }

    public static function date(CarbonInterface|string $date): string
    {
        return Carbon::parse($date)->format('j F Y');
    }
}
