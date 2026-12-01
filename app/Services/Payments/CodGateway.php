<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

class CodGateway extends AbstractHmacPaymentGateway
{
    public function code(): string
    {
        return 'cod';
    }

    public function isMock(): bool
    {
        return false;
    }

    public function initiate(Order $order, Payment $payment): array
    {
        return [
            'gateway' => 'cod',
            'is_mock' => false,
            'label' => 'Thanh toán khi nhận hàng (COD)',
            'transfer_reference' => 'COD-'.$order->order_code,
            'amount' => (string) $order->grand_total,
            'currency' => $order->currency,
            'expires_at' => null,
            'instructions' => 'Thanh toán tiền mặt hoặc chuyển khoản trực tiếp khi nhận linh kiện.',
        ];
    }

    public function verifySignature(array $payload, string $signature): bool
    {
        // COD does not accept external payment gateway webhooks.
        return false;
    }
}
