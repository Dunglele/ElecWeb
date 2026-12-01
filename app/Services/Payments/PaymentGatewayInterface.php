<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

interface PaymentGatewayInterface
{
    public function code(): string;

    public function isMock(): bool;

    /**
     * Initiate a payment attempt. Never marks the payment or order as paid.
     *
     * @return array<string, mixed>
     */
    public function initiate(Order $order, Payment $payment): array;

    /**
     * Verify gateway callback/webhook HMAC signature.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifySignature(array $payload, string $signature): bool;

    /**
     * Compute canonical HMAC signature for webhook verification & testing.
     *
     * @param  array<string, mixed>  $payload
     */
    public function signPayload(array $payload): string;
}
