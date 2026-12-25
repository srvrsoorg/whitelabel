<?php

namespace App\Services\Cloud;

use Exception;

/** No answer, or not now: nobody knows whether the cloud company did what was asked. */
class CloudSilent extends Exception
{
    public function __construct(string $message = 'There was no answer.')
    {
        parent::__construct($message);
    }
}
