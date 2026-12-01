<?php

namespace App\Services\Checkout;

use RuntimeException;

class IdempotencyConflictException extends RuntimeException {}
