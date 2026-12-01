<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

class MomoGateway extends AbstractHmacPaymentGateway
{
    public function code(): string
    {
        return 'momo';
    }

    public function initiate(Order $order, Payment $payment): array
    {
        $this->assertModeAllowed();

        $reference = 'MOMO-'.$order->order_code.'-'.$payment->id;

        return [
            'gateway' => 'momo',
            'is_mock' => $this->isMock(),
            'label' => $this->isMock() ? '[MOCK] MoMo Sandbox Adapter' : 'MoMo',
            'transfer_reference' => $reference,
            'amount' => (string) $order->grand_total,
            'currency' => $order->currency,
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'instructions' => $this->isMock()
                ? '[MOCK] Ví MoMo đang chạy chế độ mô phỏng; trạng thái thanh toán chỉ thay đổi khi nhận callback hợp lệ có chữ ký HMAC.'
                : 'Thanh toán qua ví điện tử MoMo.',
        ];
    }
}
