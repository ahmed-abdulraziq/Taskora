<?php

namespace App\Domain\Identity\Support;

use RuntimeException;

/**
 * An ID token from the mobile app that Taskora can't trust: bad
 * signature, expired, someone else's or from the wrong issuer.
 */
class InvalidIdToken extends RuntimeException {}
