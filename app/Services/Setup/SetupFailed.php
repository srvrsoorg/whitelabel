<?php

namespace App\Services\Setup;

use RuntimeException;

/** The setup can't go on; the message says why. Never holds the licence key or the password. */
class SetupFailed extends RuntimeException {}
