<?php

namespace App\Services\Auth;

use RuntimeException;

/**
 * An account operation refused for a reason the administrator can act on. The message
 * is shown as is and holds no number.
 */
class PhoneChangeRefused extends RuntimeException {}
