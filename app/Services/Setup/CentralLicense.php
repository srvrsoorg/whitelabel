<?php

namespace App\Services\Setup;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Asks Central whether this licence key belongs to this panel's domain. */
class CentralLicense
{
    /**
     * @return bool false when Central could not be asked: the key came from Central, so the setup goes on
     *
     * @throws SetupFailed Central refused the key or the domain
     */
    public function verify(#[\SensitiveParameter] string $key, string $domain): bool
    {
        $url = rtrim((string) config('app.serveravatar'), '/');

        if ($url === '') {
            return false;
        }

        try {
            $response = Http::withToken($key)->acceptJson()->connectTimeout(5)->timeout(15)
                ->get($url.'/api/v1/reseller-panel/license', ['domain' => $domain]);
        } catch (ConnectionException) {
            return false;
        }

        if (in_array($response->status(), [401, 403, 409], true)) {
            $message = $response->json('message');

            throw new SetupFailed(is_string($message) ? $message : 'ServerAvatar refused the licence of this panel.');
        }

        return $response->successful();
    }
}
