<?php

namespace App\Mail;

use App\Models\Product;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WatchlistRestockAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly Product $product,
        public readonly int $availableStock,
    ) {}

    public function envelope(): Envelope
    {
        $mailer = (string) config('mail.default', 'log');
        $prefix = in_array($mailer, ['log', 'array'], true) ? '[MOCK/LOG] ' : '';

        return new Envelope(
            subject: "{$prefix}[ElecWeb HUIT] Linh kiện {$this->product->mpn} đã có hàng trở lại",
        );
    }

    public function content(): Content
    {
        $mailer = (string) config('mail.default', 'log');
        $mockNote = in_array($mailer, ['log', 'array'], true)
            ? '<p><em>[Chế độ gửi thư cục bộ / Mailer: '.e($mailer).']</em></p>'
            : '';

        $html = '<h2>ElecWeb HUIT — Thông báo có hàng trở lại (Watchlist)</h2>'
            .$mockNote
            .'<p>Xin chào '.e((string) $this->user->name).',</p>'
            .'<p>Linh kiện bạn đang theo dõi đã nhập kho và sẵn sàng đặt hàng:</p>'
            .'<ul>'
            .'<li><strong>MPN:</strong> '.e((string) $this->product->mpn).'</li>'
            .'<li><strong>ElecWeb SKU:</strong> '.e((string) $this->product->elecweb_sku).'</li>'
            .'<li><strong>Tên linh kiện:</strong> '.e((string) $this->product->name).'</li>'
            .'<li><strong>Tồn kho khả dụng:</strong> '.number_format($this->availableStock).' cái</li>'
            .'</ul>'
            .'<p>Bạn có thể tắt thông báo tồn kho bất cứ lúc nào trong trang Quản lý Tài khoản ElecWeb HUIT.</p>';

        return new Content(htmlString: $html);
    }
}
