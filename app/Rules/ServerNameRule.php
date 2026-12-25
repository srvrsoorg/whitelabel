<?php

namespace App\Rules;

use App\Models\Server\Server;
use App\Services\Central\CentralApi;
use App\Services\Central\CentralException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A name no server of the reseller has. All customers' servers count: ServerAvatar gives a second
 * request for a name being made the first one's server.
 */
class ServerNameRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (Server::query()->where('name', $value)->exists()) {
            $fail('The :attribute already exists.')->translate();

            return;
        }

        try {
            app(CentralApi::class)->checkName((string) $value);
        } catch (CentralException $e) {
            $fail($e->getMessage());
        }
    }
}
