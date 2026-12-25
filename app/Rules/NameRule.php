<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The name of a person, a company or a city, such as O'Brien, Anne-Marie, ACME Ltd. or Shop 24.
 * A web address is no name: anybody can register, and the name is in the emails.
 */
class NameRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match("/\A[\p{L}\p{N}][\p{L}\p{M}\p{N} .,&'’\-]*\z/u", $value)) {
            $fail("The :attribute can only have letters, numbers, spaces and these signs: ' - . , &")->translate();
        } elseif (preg_match('/\.\p{L}{2}/u', $value)) {
            $fail('The :attribute can not be a web address. Please add a space after the dot.')->translate();
        }
    }
}
