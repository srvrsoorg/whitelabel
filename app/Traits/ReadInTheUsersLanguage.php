<?php

namespace App\Traits;

use App\Services\LogLine;
use Illuminate\Database\Eloquent\Casts\Attribute;

/** The content of a line in an activity log. It is saved in English. */
trait ReadInTheUsersLanguage
{
    protected function initializeReadInTheUsersLanguage(): void
    {
        $this->mergeFillable(['parts'])->mergeCasts(['parts' => 'array'])->makeHidden('parts');
    }

    protected function content(): Attribute
    {
        return Attribute::get(fn (?string $english) => app()->isLocale('en') || ! $this->parts
            ? $english
            : LogLine::fromParts($this->parts)->in(app()->getLocale()));
    }
}
