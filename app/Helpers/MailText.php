<?php

namespace App\Helpers;

use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class MailText
{
    /**
     * What a person wrote, in a Markdown email: with its line breaks and nothing else. On one line in
     * its own block, so that Markdown makes no links, images or headings of it.
     */
    public static function plain(?string $text): HtmlString
    {
        $lines = preg_replace('/\R/u', '<br>', e(Str::limit(trim((string) $text), 3000)));

        return new HtmlString('<div style="border-left: 3px solid #d1d5db; padding-left: 12px; margin: 16px 0;">'.$lines.'</div>');
    }
}
