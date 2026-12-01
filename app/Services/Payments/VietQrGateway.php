<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\Payment;

class VietQrGateway extends AbstractHmacPaymentGateway
{
    public function code(): string
    {
        return 'vietqr';
    }

    public function initiate(Order $order, Payment $payment): array
    {
        $this->assertModeAllowed();

        $bankName = (string) config('payments.gateways.vietqr.bank_name', '[MOCK] Vietcombank HUIT Sandbox');
        $accountNumber = (string) config('payments.gateways.vietqr.account_number', '0000000000');
        $accountName = (string) config('payments.gateways.vietqr.account_name', 'ELECWEB HUIT [MOCK]');
        $reference = 'ELECWEB HUIT '.$order->order_code;
        $amountInt = (int) round((float) $order->grand_total);

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="220" height="220" viewBox="0 0 220 220">'
            .'<rect width="220" height="220" fill="#FFFFFF" stroke="#004A85" stroke-width="3"/>'
            .'<rect x="16" y="16" width="52" height="52" fill="#003366"/><rect x="24" y="24" width="36" height="36" fill="#FFFFFF"/><rect x="32" y="32" width="20" height="20" fill="#003366"/>'
            .'<rect x="152" y="16" width="52" height="52" fill="#003366"/><rect x="160" y="24" width="36" height="36" fill="#FFFFFF"/><rect x="168" y="32" width="20" height="20" fill="#003366"/>'
            .'<rect x="16" y="152" width="52" height="52" fill="#003366"/><rect x="24" y="160" width="36" height="36" fill="#FFFFFF"/><rect x="32" y="168" width="20" height="20" fill="#003366"/>'
            .'<text x="110" y="104" text-anchor="middle" font-family="monospace" font-size="11" font-weight="bold" fill="#B45309">'.($this->isMock() ? '[MOCK VIETQR]' : 'VIETQR').'</text>'
            .'<text x="110" y="122" text-anchor="middle" font-family="monospace" font-size="10" fill="#003366">'.htmlspecialchars($order->order_code, ENT_XML1).'</text>'
            .'<text x="110" y="138" text-anchor="middle" font-family="monospace" font-size="10" fill="#157347">'.number_format($amountInt, 0, ',', '.').' VND</text>'
            .'</svg>';

        return [
            'gateway' => 'vietqr',
            'is_mock' => $this->isMock(),
            'label' => $this->isMock() ? '[MOCK] VietQR Sandbox' : 'VietQR',
            'bank_name' => $bankName,
            'account_number' => $accountNumber,
            'account_name' => $accountName,
            'transfer_reference' => $reference,
            'qr_url' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'amount' => (string) $order->grand_total,
            'currency' => $order->currency,
            'expires_at' => $payment->expires_at?->toIso8601String(),
        ];
    }
}
