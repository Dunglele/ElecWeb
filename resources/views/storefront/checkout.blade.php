@php
    $rawStep = $step ?? request()->query('step', 1);
    $step = (is_scalar($rawStep) && is_numeric($rawStep)) ? (int) $rawStep : 1;
    if ($step < 1 || $step > 3) {
        $step = 1;
    }
    $checkout = $checkout ?? [];
    $addresses = $addresses ?? collect();
    $vatProfiles = $vatProfiles ?? collect();
    $totals = $totals ?? [];
    $items = $items ?? collect();
    $idempotencyKey = $idempotencyKey ?? ('chk-' . bin2hex(random_bytes(8)));
    $paymentOptions = $paymentOptions ?? [
        'vietqr' => ['enabled' => true, 'label' => 'Chuyển khoản ngân hàng qua VietQR (Khuyên dùng)'],
        'vnpay' => ['enabled' => true, 'label' => 'Cổng thanh toán VNPAY (ATM / Visa / Mastercard / QR)'],
        'momo' => ['enabled' => true, 'label' => 'Ví điện tử MoMo'],
        'cod' => ['enabled' => true, 'label' => 'Thanh toán khi nhận hàng (COD)'],
        'po' => ['enabled' => false, 'label' => 'Đặt hàng theo Purchase Order (PO) / Công nợ', 'reason' => 'Chỉ mở cho tài khoản Doanh nghiệp B2B / Lab HUIT đã được duyệt hạn mức công nợ.'],
    ];

    $subtotal = (float) ($totals['subtotal'] ?? 0);
    $discount = (float) ($totals['discount'] ?? 0);
    $vat = (float) ($totals['vat'] ?? 0);
    $shipping = (float) ($totals['shipping'] ?? 0);
    $esd = (float) ($totals['esd'] ?? 0);
    $grandTotal = (float) ($totals['total'] ?? max(0, $subtotal - $discount + $vat + $shipping + $esd));

    $summaryItems = [];
    foreach ($items as $ci) {
        $prod = $ci->product ?? null;
        $qty = (int) ($ci->quantity ?? 1);
        $unit = (float) ($ci->unit_price_cached ?? ($prod->base_price ?? 0));
        $summaryItems[] = [
            'mpn' => $prod->mpn ?? '—',
            'name' => $prod->name ?? '',
            'qty' => $qty,
            'line_total' => $unit * $qty,
        ];
    }

    $shippingMethod = old('shipping_method', $checkout['shipping_method'] ?? 'standard_national');
    $esdPackaging = (bool) old('esd_packaging', $checkout['esd_packaging'] ?? false);
    $vatRequested = (bool) old('vat_invoice_requested', $checkout['vat_invoice_requested'] ?? false);
    $selectedPayment = old('payment_method', 'vietqr');
    $vnTwoLevelEnabled = $vnTwoLevelEnabled ?? (bool) config('commerce.vn_address_two_level_enabled', true);
    $vnDatasetVersion = isset($vnDataset) && $vnDataset ? $vnDataset->version : null;
@endphp

@extends('layouts.checkout', [
    'title' => 'Thanh toán Bước ' . $step . '/3 | ElecWeb HUIT',
    'step' => $step,
])

@section('content')
<div class="space-y-4">
    <h1 class="text-[#003366]">
        @if ($step === 1)
            Bước 1: Địa chỉ &amp; Thông tin giao nhận
        @elseif ($step === 2)
            Bước 2: Vận chuyển, Đóng gói ESD &amp; Hóa đơn VAT
        @else
            Bước 3: Phương thức thanh toán &amp; Xác nhận đặt hàng
        @endif
    </h1>

    @if ($errors->any())
        <div role="alert" class="rounded-[6px] border border-[#B91C1C]/40 bg-[#FEE2E2] p-3 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Mobile/Tablet Summary Accordion (< 1024px) --}}
    <div class="lg:hidden">
        <x-checkout-summary-accordion
            id="ew-checkout-summary-mobile"
            :items="$summaryItems"
            :subtotal-excl="$subtotal"
            :discount="$discount"
            :vat-amount="$vat"
            :shipping="$shipping + $esd"
            :total="$grandTotal"
            :esd-packaging="$esdPackaging"
        />
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-12 items-start">
        {{-- Left 65% (8 cols) --}}
        <div class="lg:col-span-8 space-y-4">
            @if ($step === 1)
                <form method="POST" action="/checkout/details" data-submit-lock data-checkout-step1 class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-6 space-y-5">
                    @csrf
                    <input type="hidden" name="step" value="1">
                    <input type="hidden" name="next_step" value="2">

                    @if ($addresses->isNotEmpty())
                        <fieldset class="space-y-2">
                            <legend class="text-[14px] font-semibold text-[#004A85]">Chọn từ Sổ địa chỉ đã lưu</legend>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                @foreach ($addresses as $addr)
                                    <label class="flex cursor-pointer items-start gap-2 rounded-[4px] border border-[#D0D7DE] p-3 text-[13px] hover:bg-[#F4F6F9]">
                                        <input
                                            type="radio"
                                            name="address_id"
                                            value="{{ $addr->id }}"
                                            @checked((string) old('address_id', $checkout['address_id'] ?? '') === (string) $addr->id)
                                            data-saved-address
                                            data-addr-name="{{ $addr->recipient_name }}"
                                            data-addr-phone="{{ $addr->phone }}"
                                            data-addr-email="{{ $addr->email }}"
                                            data-addr-line1="{{ $addr->street_address }}"
                                            data-addr-ward="{{ $addr->ward }}"
                                            data-addr-district="{{ $addr->district }}"
                                            data-addr-province="{{ $addr->province }}"
                                            data-addr-province-code="{{ $addr->province_code }}"
                                            data-addr-ward-code="{{ $addr->ward_code }}"
                                            data-addr-model="{{ $addr->address_model ?? 'legacy_3level' }}"
                                            class="mt-0.5 accent-[#004A85]"
                                        >
                                        <span class="min-w-0">
                                            <span class="flex flex-wrap items-center gap-1.5 font-semibold text-[#1A202C]">
                                                <span>{{ $addr->recipient_name }} · {{ $addr->phone }}</span>
                                                @if ($addr->isLegacy())
                                                    <span class="rounded-[3px] bg-[#FEF3C7] px-1.5 py-0.5 text-[10.5px] font-semibold text-[#92400E]">Cũ 3 cấp</span>
                                                @else
                                                    <span class="rounded-[3px] bg-[#EBF3FA] px-1.5 py-0.5 text-[10.5px] font-semibold text-[#004A85]">2 cấp 2026</span>
                                                @endif
                                            </span>
                                            <span class="block text-[12px] text-[#4A5568]">{{ $addr->formattedAddress() }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif

                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                        <x-input name="address_name" label="Họ tên người nhận" :value="$checkout['address_name'] ?? ''" :required="true" />
                        <x-input name="address_phone" type="tel" label="Số điện thoại" :value="$checkout['address_phone'] ?? ''" :required="true" />
                    </div>

                    <x-input name="address_email" type="email" label="Email nhận xác nhận &amp; hóa đơn" :value="$checkout['address_email'] ?? ''" :required="true" />

                    <x-vn-address-selector
                        id-prefix="checkout-shipping"
                        province-code-name="shipping_province_code"
                        ward-code-name="shipping_ward_code"
                        province-name-field="province"
                        ward-name-field="ward"
                        district-name-field="district"
                        :province-code="$checkout['shipping_province_code'] ?? $checkout['province_code'] ?? ''"
                        :ward-code="$checkout['shipping_ward_code'] ?? $checkout['ward_code'] ?? ''"
                        :province-label="$checkout['province'] ?? ''"
                        :ward-label="$checkout['ward'] ?? ''"
                        :district-label="$checkout['district'] ?? ''"
                        :address-model="$checkout['address_model'] ?? null"
                        :enabled="$vnTwoLevelEnabled"
                        :dataset-version="$vnDatasetVersion"
                        :required="true"
                    />

                    <x-input name="address_line1" label="Địa chỉ chi tiết (Số nhà, tên đường / Phòng Lab HUIT)" :value="$checkout['address_line1'] ?? ''" :required="true" />

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#D0D7DE] pt-4">
                        <x-button href="/cart" variant="outline" size="md">← Quay lại giỏ hàng</x-button>
                        <x-button type="submit" variant="primary" size="lg">
                            Tiếp tục: Vận chuyển &amp; VAT →
                        </x-button>
                    </div>
                </form>

            @elseif ($step === 2)
                <form method="POST" action="/checkout/details" data-submit-lock data-checkout-step2 class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-6 space-y-5">
                    @csrf
                    <input type="hidden" name="step" value="2">
                    <input type="hidden" name="next_step" value="3">

                    <fieldset class="space-y-2.5">
                        <legend class="text-[15px] font-semibold text-[#004A85]">Phương thức giao nhận</legend>
                        @foreach ([
                            'huit_pickup' => ['title' => 'Nhận trực tiếp tại Quầy Hỗ trợ Linh kiện — Cơ sở HUIT', 'desc' => 'Miễn phí vận chuyển · Không cần mã vận đơn ngoài · Phù hợp sinh viên & Lab HUIT.'],
                            'express_hcm' => ['title' => 'Giao hỏa tốc nội thành TP.HCM (2–4 giờ)', 'desc' => 'Phí vận chuyển tính theo biểu phí hiện hành từ máy chủ.'],
                            'standard_national' => ['title' => 'Giao hàng tiêu chuẩn toàn quốc', 'desc' => 'Giao qua đơn vị vận chuyển toàn quốc có mã vận đơn theo dõi.'],
                        ] as $mVal => $mMeta)
                            <label class="flex min-h-[56px] cursor-pointer items-start gap-2.5 rounded-[4px] border p-3 text-[13px] {{ $shippingMethod === $mVal ? 'border-[#004A85] bg-[#EBF3FA]' : 'border-[#D0D7DE] hover:bg-[#F4F6F9]' }}">
                                <input type="radio" name="shipping_method" value="{{ $mVal }}" @checked($shippingMethod === $mVal) class="mt-0.5 accent-[#004A85]">
                                <span>
                                    <span class="block font-semibold text-[#1A202C]">{{ $mMeta['title'] }}</span>
                                    <span class="block text-[12px] text-[#4A5568]">{{ $mMeta['desc'] }}</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>

                    <div class="rounded-[4px] border border-[#0F766E]/30 bg-[#CCFBF1]/35 p-3">
                        <x-checkbox
                            name="esd_packaging"
                            value="1"
                            label="Thêm gói Đóng gói chống tĩnh điện chuẩn phòng Lab (ESD Safe Packaging)"
                            :checked="$esdPackaging"
                        />
                    </div>

                    {{-- VAT Invoice Toggle & Fields --}}
                    <div class="space-y-3 border-t border-[#D0D7DE] pt-4">
                        <x-checkbox
                            name="vat_invoice_requested"
                            value="1"
                            label="Yêu cầu xuất hóa đơn giá trị gia tăng (VAT)"
                            :checked="$vatRequested"
                            data-vat-fields-toggle
                        />

                        <div data-vat-fields-panel class="{{ $vatRequested ? '' : 'hidden' }} rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3.5 space-y-3">
                            @if ($vatProfiles->isNotEmpty())
                                <div class="space-y-1.5">
                                    <div class="text-[12.5px] font-semibold text-[#004A85]">Điền nhanh từ Hồ sơ VAT đã lưu:</div>
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($vatProfiles as $vp)
                                            <button
                                                type="button"
                                                data-vat-profile-fill
                                                data-vp-company="{{ $vp->company_name }}"
                                                data-vp-tax="{{ $vp->tax_code }}"
                                                data-vp-address="{{ $vp->registered_address }}"
                                                data-vp-email="{{ $vp->invoice_email }}"
                                                data-vp-province-code="{{ $vp->province_code }}"
                                                data-vp-ward-code="{{ $vp->ward_code }}"
                                                data-vp-province-name="{{ $vp->province_name }}"
                                                data-vp-ward-name="{{ $vp->ward_name }}"
                                                class="min-h-[36px] rounded-[4px] border border-[#0070C0]/40 bg-white px-2.5 text-[12px] font-semibold text-[#004A85] hover:bg-[#EBF3FA] cursor-pointer"
                                            >
                                                {{ $vp->company_name }} ({{ $vp->tax_code }})
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <x-input name="vat_company_name" label="Tên công ty / Đơn vị" :value="$checkout['vat_company_name'] ?? ''" />
                                <x-input name="vat_tax_code" label="Mã số thuế (MST)" :value="$checkout['vat_tax_code'] ?? ''" :mono="true" />
                            </div>
                            <x-input name="vat_address" label="Địa chỉ đăng ký thuế" :value="$checkout['vat_address'] ?? ''" />
                            @if ($vnTwoLevelEnabled)
                                <x-vn-address-selector
                                    id-prefix="checkout-vat"
                                    province-code-name="vat_province_code"
                                    ward-code-name="vat_ward_code"
                                    :province-name-field="null"
                                    :ward-name-field="null"
                                    :district-name-field="null"
                                    :province-code="$checkout['vat_province_code'] ?? ''"
                                    :ward-code="$checkout['vat_ward_code'] ?? ''"
                                    :province-label="$checkout['vat_province_name'] ?? ''"
                                    :ward-label="$checkout['vat_ward_name'] ?? ''"
                                    :enabled="$vnTwoLevelEnabled"
                                    :dataset-version="$vnDatasetVersion"
                                    :required="false"
                                    :show-district-fallback="false"
                                />
                            @endif
                            <x-input name="vat_email" type="email" label="Email nhận hóa đơn điện tử" :value="$checkout['vat_email'] ?? ''" />
                            <p class="text-[11.5px] text-[#4A5568]">
                                Lưu ý: Nếu hệ thống đang ở chế độ mô phỏng chưa kết nối nhà cung cấp hóa đơn điện tử thuế, chứng từ PDF xuất ra sẽ gắn nhãn bản mô phỏng (không có giá trị kê khai thuế).
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#D0D7DE] pt-4">
                        <x-button href="/checkout?step=1" variant="outline" size="md">← Quay lại Bước 1</x-button>
                        <x-button type="submit" variant="primary" size="lg">
                            Tiếp tục: Thanh toán &amp; Xác nhận →
                        </x-button>
                    </div>
                </form>

            @else
                <form method="POST" action="/checkout/order" enctype="multipart/form-data" data-submit-lock data-checkout-step3 class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-6 space-y-5">
                    @csrf
                    <input type="hidden" name="idempotency_key" value="{{ $idempotencyKey }}">

                    <fieldset class="space-y-2.5">
                        <legend class="text-[15px] font-semibold text-[#004A85]">Chọn phương thức thanh toán</legend>
                        @foreach ($paymentOptions as $pmCode => $pm)
                            @php
                                $enabled = (bool) ($pm['enabled'] ?? true);
                                $reason = $pm['reason'] ?? null;
                            @endphp
                            <label class="flex min-h-[56px] items-start gap-2.5 rounded-[4px] border p-3 text-[13px] {{ ! $enabled ? 'border-[#D0D7DE] bg-[#F4F6F9] opacity-65 cursor-not-allowed' : ($selectedPayment === $pmCode ? 'border-[#004A85] bg-[#EBF3FA] cursor-pointer' : 'border-[#D0D7DE] hover:bg-[#F4F6F9] cursor-pointer') }}">
                                <input
                                    type="radio"
                                    name="payment_method"
                                    value="{{ $pmCode }}"
                                    @checked($enabled && $selectedPayment === $pmCode)
                                    @disabled(! $enabled)
                                    data-payment-method-radio
                                    class="mt-0.5 accent-[#004A85]"
                                >
                                <span>
                                    <span class="block font-semibold text-[#1A202C]">{{ $pm['label'] ?? strtoupper($pmCode) }}</span>
                                    @if ($reason)
                                        <span class="block text-[12px] text-[#B45309]">{{ $reason }}</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </fieldset>

                    {{-- PO Fields (shown when payment_method === 'po' and enabled) --}}
                    <div data-po-fields-panel class="{{ $selectedPayment === 'po' ? '' : 'hidden' }} rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3.5 space-y-3">
                        <div class="text-[13px] font-semibold text-[#004A85]">Thông tin Purchase Order (PO)</div>
                        <x-input name="po_number" label="Số PO" :mono="true" placeholder="VD: PO-2026-0045" />
                        <div class="space-y-1">
                            <label for="ew-po-file" class="block text-[13px] font-semibold text-[#1A202C]">Tệp đính kèm PO (PDF)</label>
                            <input id="ew-po-file" type="file" name="po_file" accept="application/pdf" class="block w-full text-[13px] text-[#4A5568]">
                        </div>
                    </div>

                    <div class="rounded-[4px] border border-[#B45309]/35 bg-[#FEF3C7]/60 p-3 text-[12.5px] text-[#92400E]">
                        <strong>Chế độ thử nghiệm / Sandbox (nếu chưa cấu hình cổng thật):</strong> Các phương thức thanh toán trực tuyến hiển thị nhãn <span class="ew-mono">[MOCK]</span> khi chạy môi trường mô phỏng và không thực hiện giao dịch ngân hàng thật.
                    </div>

                    <div class="rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-3 text-[12.5px] text-[#4A5568]">
                        Giá và tồn kho được kiểm tra khi đặt hàng. Chuyển khoản được xác nhận sau khi nhận thanh toán.
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#D0D7DE] pt-4">
                        <x-button href="/checkout?step=2" variant="outline" size="md">← Quay lại Bước 2</x-button>
                        <x-button type="submit" variant="cta" size="lg">
                            Đặt hàng &amp; Thanh toán
                        </x-button>
                    </div>
                </form>
            @endif
        </div>

        {{-- Right 35% (4 cols) Desktop Sticky Summary --}}
        <div class="hidden lg:block lg:col-span-4">
            <x-checkout-summary-accordion
                id="ew-checkout-summary-desktop"
                :items="$summaryItems"
                :subtotal-excl="$subtotal"
                :discount="$discount"
                :vat-amount="$vat"
                :shipping="$shipping + $esd"
                :total="$grandTotal"
                :esd-packaging="$esdPackaging"
            />
        </div>
    </div>
</div>
@endsection
