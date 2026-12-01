<?php

namespace App\Mail;

use App\Models\Rfq;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RfqQuotationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Rfq $rfq,
        public readonly string $pdfBinary,
    ) {}

    public function envelope(): Envelope
    {
        $mailer = (string) config('mail.default', 'log');
        $prefix = in_array($mailer, ['log', 'array'], true) ? '[MOCK/LOG] ' : '';

        return new Envelope(
            subject: "{$prefix}[ElecWeb HUIT] Báo giá chính thức {$this->rfq->rfq_code}",
        );
    }

    public function content(): Content
    {
        $this->rfq->loadMissing('items.product');

        $rows = '';
        foreach ($this->rfq->items as $item) {
            $unit = number_format((float) ($item->quoted_unit_price ?? 0), 0, ',', '.');
            $rows .= '<li>'
                .e((string) $item->requested_mpn)
                .' — SL: '.(int) $item->requested_qty
                .' — Đơn giá duyệt: '.$unit.' ₫ (chưa VAT)</li>';
        }

        $total = number_format((float) ($this->rfq->quoted_total ?? 0), 0, ',', '.');
        $validUntil = $this->rfq->valid_until?->format('d/m/Y') ?? '7 ngày';
        $mailer = (string) config('mail.default', 'log');
        $mockNote = in_array($mailer, ['log', 'array'], true)
            ? '<p><em>[Chế độ gửi thư cục bộ / Mailer: '.e($mailer).']</em></p>'
            : '';

        $html = '<h2>ElecWeb HUIT — Báo giá chính thức '.e((string) $this->rfq->rfq_code).'</h2>'
            .$mockNote
            .'<p>Kính gửi Quý khách / Đơn vị '.e((string) ($this->rfq->company_or_lab_name ?: $this->rfq->contact_email)).',</p>'
            .'<p>Bộ phận kinh doanh ElecWeb HUIT gửi kèm tệp PDF báo giá chi tiết:</p>'
            .'<ul>'.$rows.'</ul>'
            .'<p><strong>Tổng cộng (chưa VAT): '.$total.' ₫</strong></p>'
            .'<p>Hiệu lực báo giá đến hết ngày: <strong>'.e($validUntil).'</strong>.</p>'
            .'<p>Vui lòng truy cập mục <em>Báo giá (RFQ)</em> trong tài khoản để xác nhận và tiến hành thanh toán qua Checkout.</p>';

        return new Content(htmlString: $html);
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn (): string => $this->pdfBinary,
                $this->rfq->rfq_code.'-quotation.pdf'
            )->withMime('application/pdf'),
        ];
    }
}
