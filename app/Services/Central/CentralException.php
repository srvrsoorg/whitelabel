<?php

namespace App\Services\Central;

use Exception;

/**
 * ServerAvatar refused a request, or did not answer. The message may be shown: to a customer it names
 * neither ServerAvatar nor the reseller's plan, to the administrator it says what is wrong.
 */
class CentralException extends Exception
{
    /** About the reseller's licence, plan or account. */
    private const RESELLERS_OWN = [
        'reseller_panel_inactive', 'reseller_panel_license_invalid', 'reseller_panel_too_many_attempts',
        'reseller_panel_organization_not_found', 'plan_limit_reached',
    ];

    private function __construct(string $message, public readonly ?string $reason = null, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    /** No answer, or not one of ours: nothing is known about what was asked. */
    public static function unavailable(): self
    {
        return new self(self::forAdministrator()
            ? 'ServerAvatar could not be reached. Please try again in a moment.'
            : 'The service could not be reached. Please try again in a moment.', 'unavailable');
    }

    /** A server whose number in ServerAvatar is not known (yet). */
    public static function notLinked(): self
    {
        return new self(self::forAdministrator()
            ? 'This server was not found in your ServerAvatar account by its IP address.'
            : 'This server is not connected yet. Please contact your administrator.', 'not_linked');
    }

    public static function refused(int $status, ?string $code, ?string $message): self
    {
        if (! self::forAdministrator() && in_array($code, self::RESELLERS_OWN, true)) {
            $message = 'This is not possible at the moment. Please contact your administrator.';
        }

        return new self($message ?? 'This request was refused.', $code, $status);
    }

    /** Also for jobs and commands, whose message only a log gets. */
    private static function forAdministrator(): bool
    {
        $user = auth()->user();

        return $user === null || $user->isSuperAdmin();
    }

    public function isUnavailable(): bool
    {
        return $this->reason === 'unavailable';
    }

    public function isNotFound(): bool
    {
        return $this->reason === 'reseller_panel_server_not_found';
    }
}
