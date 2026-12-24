<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Google2FA;

/**
 * The second step of a login. The first one, the right password, gives a pass; without it a right
 * code opens nothing.
 */
class TwoFactorLogin
{
    private const MINUTES = 10;

    public function pass(User $user): string
    {
        $pass = Str::random(64);
        Cache::put($this->key($pass), ['user' => $user->id, 'password' => sha1($user->password)], now()->addMinutes(self::MINUTES));

        return $pass;
    }

    /** Whose pass it is; null when it is wrong, old or used, or the password was changed since. */
    public function user(?string $pass): ?User
    {
        $data = $pass ? Cache::get($this->key($pass)) : null;
        $user = $data ? User::find($data['user']) : null;

        return $user && $user->two_fa_enable && hash_equals($data['password'], sha1($user->password)) ? $user : null;
    }

    public function forget(?string $pass): void
    {
        Cache::forget($this->key((string) $pass));
    }

    /** A code of the app or of the email, whichever this user has, or a backup code. Both of the last two count once. */
    public function codeIsRight(User $user, string $code): bool
    {
        if ($user->google2fa_enable) {
            if ($user->google2fa_secret && (new Google2FA)->verifyKey($user->google2fa_secret, $code, 0)) {
                return true;
            }
        } elseif ($user->twoFa()->where('token', $code)->where('expires_at', '>', now())->update(['expires_at' => now()]) === 1) {
            return true;
        }

        return $user->backupCodes()->where('backup_code', $code)->where('used', false)->update(['used' => true]) === 1;
    }

    private function key(string $pass): string
    {
        return 'two-fa-login:'.hash('sha256', $pass);
    }
}
