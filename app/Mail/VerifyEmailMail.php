<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyEmailMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $verificationUrl,
        public readonly bool $isMock = true,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->isMock ? '[MOCK] ' : '';

        return new Envelope(
            subject: "{$prefix}[ElecWeb HUIT] Xác thực địa chỉ email tài khoản",
        );
    }

    public function content(): Content
    {
        $mockBanner = $this->isMock
            ? "[MOCK EMAIL ADAPTER] Email gửi ở chế độ mô phỏng/sandbox.\n\n"
            : '';

        $body = $mockBanner
            ."Xin chào {$this->user->name},\n\n"
            ."Vui lòng mở liên kết sau để xác thực email tài khoản ElecWeb HUIT của bạn:\n"
            ."{$this->verificationUrl}\n\n"
            ."Liên kết có hiệu lực trong 60 phút.\n"
            ."Trân trọng,\nElecWeb HUIT";

        return new Content(text: null, htmlString: nl2br(e($body)));
    }
}
