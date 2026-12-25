<?php

namespace App\Services\Server;

use Exception;

/** Why a customer can't upgrade a server now. The message is for the customer. */
class UpgradeRefused extends Exception {}
