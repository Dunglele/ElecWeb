<?php

namespace App\Services\Payments;

use RuntimeException;

/**
 * Base adapter for HMAC-verified sandbox/mock payment gateways.
 *
 * Security invariant (Fail-Closed in Production):
 * - Stub/generic-HMAC adapters MUST declare `supportsProduction() === false`.
 * - When `payments.mode === 'production'` and `!supportsProduction()`, initiation and webhook
 *   verification FAIL CLOSED unconditionally — even if a webhook secret env var is populated.
 * - Stub adapters ALWAYS return `isMock() === true` so UI/logs never claim official merchant settlement.
 */
abstract class AbstractHmacPaymentGateway implements PaymentGatewayInterface
{
    public function supportsProduction(): bool
    {
        return false;
    }

    public function isMock(): bool
    {
        if (! $this->supportsProduction()) {
            return true;
        }

        return (string) config('payments.mode', 'mock') !== 'production';
    }

    protected function assertModeAllowed(): void
    {
        if ((string) config('payments.mode', 'mock') === 'production' && ! $this->supportsProduction()) {
            throw new RuntimeException(
                "Cổng thanh toán '{$this->code()}' chưa tích hợp giao thức API merchant thật nên bị khóa cứng (fail-closed) ở chế độ production."
            );
        }
    }

    public function verifySignature(array $payload, string $signature): bool
    {
        if ((string) config('payments.mode', 'mock') === 'production' && ! $this->supportsProduction()) {
            return false;
        }

        $secret = $this->resolveWebhookSecret();
        if ($secret === '' || trim($signature) === '') {
            return false;
        }

        $expected = $this->signPayload($payload);

        return hash_equals($expected, trim($signature));
    }

    public function signPayload(array $payload): string
    {
        $secret = $this->resolveWebhookSecret();
        $canonical = implode('|', [
            $this->code(),
            (string) ($payload['order_code'] ?? ''),
            (string) ($payload['gateway_transaction_id'] ?? ''),
            (string) ($payload['amount'] ?? ''),
            strtoupper((string) ($payload['currency'] ?? '')),
            strtolower((string) ($payload['status'] ?? '')),
        ]);

        return hash_hmac('sha256', $canonical, $secret);
    }

    protected function resolveWebhookSecret(): string
    {
        $configured = (string) config("payments.gateways.{$this->code()}.webhook_secret", '');
        if ($configured !== '') {
            return $configured;
        }

        if (app()->environment('production') || (string) config('payments.mode', 'mock') === 'production') {
            return '';
        }

        $appKey = (string) config('app.key', '');

        return $appKey !== '' ? hash_hmac('sha256', 'elecweb-webhook-'.$this->code(), $appKey) : '';
    }
}
