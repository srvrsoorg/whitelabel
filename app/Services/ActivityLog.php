<?php

namespace App\Services;

use App\Helpers\MailText;
use App\Models\Admin\Configuration\CloudProvider;
use App\Models\Server\Server;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The activity logs: what happened, by whom, from which address.
 *
 * A customer reads the own log only, so what an administrator did there says so and does not show the
 * administrator's address. Passwords, keys and codes never go in: only that they were changed.
 * A line that can't be saved never stops what was done.
 */
class ActivityLog
{
    /** The session of an administrator inside a customer's account has a token with this name. */
    public const SWITCHED = 'switched_by_admin:';

    /** Something the customer did, or an administrator inside the customer's account. */
    public static function customer(User $user, string $on, string $action, string $content): void
    {
        self::isSwitched()
            ? self::byAdministrator($user, $on, $action, $content)
            : self::save($user, $on, $action, $content, request()->ip());
    }

    /** Something an administrator did with a customer's account. */
    public static function byAdministrator(User $user, string $on, string $action, string $content): void
    {
        self::save($user, $on, $action, preg_replace('/\.?\z/', ' (by an administrator).', $content, 1), null);
    }

    /** Something the panel did by itself. */
    public static function system(User $user, string $on, string $action, string $content): void
    {
        self::save($user, $on, $action, $content, null);
    }

    /** The log of the administrators. */
    public static function administrator(string $on, string $action, string $content, ?User $administrator = null): void
    {
        $administrator ??= Auth::user();
        rescue(fn () => $administrator?->adminActivities()->create([
            'on' => $on, 'action' => $action, 'content' => $content, 'ip' => request()->ip(),
        ]));
    }

    private static function save(User $user, string $on, string $action, string $content, ?string $ip): void
    {
        rescue(fn () => $user->activities()->create([
            'on' => $on, 'action' => $action, 'content' => $content, 'ip' => $ip,
        ]));
    }

    private static function isSwitched(): bool
    {
        $token = Auth::user()?->currentAccessToken();

        return $token instanceof PersonalAccessToken && str_starts_with((string) $token->name, self::SWITCHED);
    }

    // ---- Words -------------------------------------------------------------

    /** "customer Ann (#5)" */
    public static function who(User $user): string
    {
        return ($user->isSuperAdmin() ? 'administrator' : 'customer')." {$user->name} (#{$user->id})";
    }

    /** "my-shop (192.0.2.10)" */
    public static function server(Server $server): string
    {
        // A server being made has no address of its own yet.
        return $server->name.(in_array($server->ip, [null, '', '8.8.8.8'], true) ? '' : " ({$server->ip})");
    }

    public static function cloud(CloudProvider $cloud): string
    {
        return ['digitalocean' => 'DigitalOcean', 'hetzner' => 'Hetzner', 'lightsail' => 'Amazon Lightsail', 'linode' => 'Linode', 'vultr' => 'Vultr'][$cloud->provider] ?? ucfirst($cloud->provider);
    }

    /**
     * What is different, as "credits from $10.00 to $50.00, password". Empty when nothing is.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, string>  $names  field => "credits|money" (old and new amount), "email|text"
     *                                        (old and new text) or "address" (only that it changed)
     */
    public static function changes(array $before, array $after, array $names): string
    {
        $changes = [];
        foreach ($names as $field => $name) {
            [$name, $kind] = explode('|', $name) + [1 => ''];
            $show = fn (mixed $value): string => match (true) {
                is_array($value) => (string) json_encode($value),
                $kind === 'money' => MailText::money($value),
                default => trim((string) $value),
            };
            [$old, $new] = [$show($before[$field] ?? null), $show($after[$field] ?? null)];
            if ($old === $new) {
                continue;
            }
            $changes[] = $kind === '' ? $name : "{$name} from ".($old === '' ? 'nothing' : $old).' to '.($new === '' ? 'nothing' : $new);
        }

        return implode(', ', $changes);
    }
}
