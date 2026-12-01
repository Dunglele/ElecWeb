<dl class="rounded border bg-white p-4 space-y-2 max-w-xl">
    <div class="flex justify-between gap-4"><dt>Tiền hàng chưa VAT</dt><dd>{{ number_format((float) $totals['subtotal'], 0, ',', '.') }} ₫</dd></div>
    <div class="flex justify-between gap-4"><dt>VAT theo từng linh kiện</dt><dd>{{ number_format((float) $totals['vat'], 0, ',', '.') }} ₫</dd></div>
    <div class="flex justify-between gap-4"><dt>Phí giao hàng</dt><dd>{{ number_format((float) $totals['shipping'], 0, ',', '.') }} ₫</dd></div>
    <div class="flex justify-between gap-4 border-t pt-2 font-bold text-[#004A85]"><dt>Tổng đơn hàng</dt><dd>{{ number_format((float) $totals['total'], 2, ',', '.') }} ₫</dd></div>
</dl>
