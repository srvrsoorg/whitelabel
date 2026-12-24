<?php

namespace App\Enums;

/** Why a server is deleted, for the email when its machine could not be. */
enum RemovalReason: string
{
    case CUSTOMER = 'customer';
    case ADMINISTRATOR = 'administrator';
    case UNPAID = 'unpaid';
    case CREATION_FAILED = 'creation_failed';
}
