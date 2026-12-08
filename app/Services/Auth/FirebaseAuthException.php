<?php

namespace App\Services\Auth;

use RuntimeException;

class FirebaseAuthException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 401,
    ) {
        parent::__construct($message);
    }
}
