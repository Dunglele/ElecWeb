<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

class VnpayGateway extends AbstractHmacPaymentGateway
{
    public function code(): string
    {
        return 'vnpay';
    }

    public function initiate(Order $order, Payment $payment): array
    {
        $this->assertModeAllowed();

        $reference = 'VNPAY-'.$order->order_code.'-'.$payment->id;

        return [
            'gateway' => 'vnpay',
            'is_mock' => $this->isMock(),
            'label' => $this->isMock() ? '[MOCK] VNPAY Sandbox Adapter' : 'VNPAY',
            'transfer_reference' => $reference,
            'amount' => (string) $order->grand_total,
            'currency' => $order->currency,
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'instructions' => $this->isMock()
                ? '[MOCK] Liên kết VNPAY đang chạy chế độ mô phỏng; trạng thái thanh toán chỉ thay đổi khi nhận webhook hợp lệ có chữ ký HMAC.'
                : 'Chuyển hướng tới cổng thanh toán VNPAY.',
        ];
    }
}
