<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly bool $isMock = true,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->isMock ? '[MOCK] ' : '';

        return new Envelope(
            subject: "{$prefix}[ElecWeb HUIT] Xác nhận đơn hàng {$this->order->order_code}",
        );
    }

    public function content(): Content
    {
        $mockBanner = $this->isMock
            ? "[MOCK EMAIL ADAPTER] Email xác nhận đơn hàng chạy ở chế độ mô phỏng/sandbox.\n\n"
            : '';

        $statusVal = is_object($this->order->status) ? $this->order->status->value : (string) $this->order->status;
        $body = $mockBanner
            ."Cảm ơn bạn đã đặt hàng tại ElecWeb HUIT.\n\n"
            ."Mã đơn hàng: {$this->order->order_code}\n"
            ."Trạng thái đơn: {$statusVal}\n"
            ."Thanh toán: {$this->order->payment_method} ({$this->order->payment_status})\n"
            ."Tổng thanh toán: {$this->order->grand_total} {$this->order->currency}\n\n"
            ."Trân trọng,\nElecWeb HUIT";

        return new Content(text: null, htmlString: nl2br(e($body)));
    }
}
