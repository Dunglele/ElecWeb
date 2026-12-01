<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $resetUrl,
        public readonly bool $isMock = true,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->isMock ? '[MOCK] ' : '';

        return new Envelope(
            subject: "{$prefix}[ElecWeb HUIT] Yêu cầu đặt lại mật khẩu",
        );
    }

    public function content(): Content
    {
        $mockBanner = $this->isMock
            ? "[MOCK EMAIL ADAPTER] Email gửi ở chế độ mô phỏng/sandbox.\n\n"
            : '';

        $body = $mockBanner
            ."Xin chào {$this->user->name},\n\n"
            ."Bạn đã yêu cầu đặt lại mật khẩu tài khoản ElecWeb HUIT.\n"
            ."Liên kết đặt lại mật khẩu (hiệu lực 60 phút):\n{$this->resetUrl}\n\n"
            ."Nếu bạn không thực hiện yêu cầu này, hãy bỏ qua email này.\n"
            ."Trân trọng,\nElecWeb HUIT";

        return new Content(text: null, htmlString: nl2br(e($body)));
    }
}
