<?php

namespace App\Services\Central;

use Exception;

/** ServerAvatar refused a request, or did not answer. The message may be shown to the user. */
class CentralException extends Exception
{
    private function __construct(string $message, public readonly ?string $reason = null, public readonly int $status = 0)
    {
        parent::__construct($message);
    }

    /** No answer, or not one of ours: nothing is known about what was asked. */
    public static function unavailable(): self
    {
        return new self('ServerAvatar could not be reached. Please try again in a moment.', 'unavailable');
    }

    /** A server whose number in ServerAvatar is not known (yet). */
    public static function notLinked(): self
    {
        return new self('This server is not connected to ServerAvatar yet. Please contact your administrator.', 'not_linked');
    }

    public static function refused(int $status, ?string $code, ?string $message): self
    {
        return new self($message ?? 'ServerAvatar refused this request.', $code, $status);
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
