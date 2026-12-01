<?php

namespace App\Services\Payments;

use RuntimeException;

class PaymentWebhookException extends RuntimeException
{
    public function __construct(string $message, public readonly int $statusCode = 400)
    {
        parent::__construct($message);
    }
}
