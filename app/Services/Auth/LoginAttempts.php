<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * How often somebody may guess. A try is counted before it is checked, one at a time: many requests
 * at once get no more tries than one after another.
 */
class LoginAttempts
{
    /** @throws TooManyAttempts */
    public function password(string $email, ?string $ip): void
    {
        $this->take($this->passwordLimits($email, $ip));
    }

    public function passwordWasRight(string $email, ?string $ip): void
    {
        $this->clear($this->passwordLimits($email, $ip));
    }

    /**
     * Only somebody who knows the password gets here, so this cannot be used to lock a stranger out.
     *
     * @throws TooManyAttempts
     */
    public function code(User $user): void
    {
        $this->take($this->codeLimits($user));
    }

    public function forgetCodes(User $user): void
    {
        $this->clear($this->codeLimits($user));
    }

    /** From one address 5 a minute; from everywhere 20, so that an owner is not locked out by another's 5. */
    private function passwordLimits(string $email, ?string $ip): array
    {
        $account = 'login:'.sha1(mb_strtolower($email));

        return ["{$account}:{$ip}" => [5, 60], $account => [20, 60]];
    }

    /** A code has 6 digits: 5 a minute alone would be 7200 guesses a day. */
    private function codeLimits(User $user): array
    {
        return ["two-fa:{$user->id}:minute" => [5, 60], "two-fa:{$user->id}:day" => [50, 86400]];
    }

    /** @param array<string, array{int, int}> $limits key => [tries, seconds] */
    private function take(array $limits): void
    {
        try {
            Cache::lock('attempts:'.array_key_last($limits), 5)->block(3, function () use ($limits) {
                foreach ($limits as $key => [$tries]) {
                    if (RateLimiter::tooManyAttempts($key, $tries)) {
                        throw new TooManyAttempts(RateLimiter::availableIn($key));
                    }
                }
                foreach ($limits as $key => [, $seconds]) {
                    RateLimiter::hit($key, $seconds);
                }
            });
        } catch (LockTimeoutException) {
            throw new TooManyAttempts(5);
        }
    }

    private function clear(array $limits): void
    {
        array_map(RateLimiter::clear(...), array_keys($limits));
    }
}
