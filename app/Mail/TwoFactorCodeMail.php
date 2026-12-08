<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TwoFactorCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly string $code,
        public readonly int $ttlMinutes = 10,
        public readonly bool $isMock = true,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = $this->isMock ? '[MOCK] ' : '';

        return new Envelope(
            subject: "{$prefix}[ElecWeb HUIT] Mã xác thực 2 lớp (2FA)",
        );
    }

    public function content(): Content
    {
        $banner = $this->isMock ? "[MOCK EMAIL ADAPTER]\n\n" : '';
        $body = $banner
            ."Xin chào {$this->user->name},\n\n"
            ."Mã xác thực 2 lớp (2FA) của bạn là: {$this->code}\n"
            ."Mã có hiệu lực trong {$this->ttlMinutes} phút và chỉ sử dụng 1 lần.\n"
            ."Nếu bạn không thực hiện thao tác này, hãy đổi mật khẩu ngay.\n\n"
            .'ElecWeb HUIT Security';

        return new Content(text: null, htmlString: nl2br(e($body)));
    }
}
