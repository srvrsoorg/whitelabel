<?php

namespace App\Services\Auth;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class TooManyAttempts extends RuntimeException
{
    public function __construct(public readonly int $seconds)
    {
        $wait = $seconds <= 90 ? max(1, $seconds).' seconds' : ($seconds <= 5400 ? ceil($seconds / 60).' minutes' : ceil($seconds / 3600).' hours');
        parent::__construct("Too many wrong attempts! Please try again in {$wait}.");
    }

    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 429, ['Retry-After' => $this->seconds]);
    }
}
