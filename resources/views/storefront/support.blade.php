@php
    $faqGroups = [
        [
            'id' => 'bom',
            'title' => 'Đặt hàng & Công cụ BOM',
            'items' => [
                ['q' => 'Tôi có thể tải file BOM từ Altium, KiCad hoặc EasyEDA không?', 'a' => 'Có. Công cụ /bom hỗ trợ tệp CSV/XLSX và cho phép ánh xạ cột MPN, Số lượng, Designator trước khi đối khớp tồn kho thực tế.'],
                ['q' => 'MOQ và bội số đặt hàng (Order Multiple) được áp dụng thế nào?', 'a' => 'Mỗi linh kiện hiển thị rõ MOQ và bội số đóng gói (Cut Tape / Reel) ngay trong Buy Box và được kiểm tra lại trên máy chủ khi thêm vào giỏ hàng.'],
            ],
        ],
        [
            'id' => 'vat',
            'title' => 'Hóa đơn VAT & Khách hàng Doanh nghiệp (B2B)',
            'items' => [
                ['q' => 'Làm sao để yêu cầu xuất hóa đơn VAT khi đặt hàng?', 'a' => 'Tại Bước 2 Checkout, bật tùy chọn Xuất hóa đơn VAT và điền thông tin MST hoặc chọn nhanh từ Hồ sơ VAT đã lưu.'],
            ],
        ],
        [
            'id' => 'esd',
            'title' => 'Đóng gói chống tĩnh điện (ESD) & Bảo hành RMA',
            'items' => [
                ['q' => 'Linh kiện bán dẫn có được đóng gói chống tĩnh điện không?', 'a' => 'Mọi linh kiện đánh dấu ESD Sensitive đều được khuyến nghị chọn gói ESD Safe Packaging chuẩn phòng Lab tại bước Vận chuyển.'],
            ],
        ],
        [
            'id' => 'huit',
            'title' => 'Chính sách Sinh viên & Phòng thí nghiệm HUIT',
            'items' => [
                ['q' => 'Sinh viên HUIT xác minh tài khoản như thế nào?', 'a' => 'Đăng ký phân loại SV/GV HUIT bằng email @huit.edu.vn hoặc tải ảnh thẻ sinh viên trong mục Hồ sơ để nhận ưu đãi linh kiện thực hành và nhận hàng miễn phí tại Quầy Hỗ trợ HUIT.'],
            ],
        ],
    ];
@endphp

@extends('layouts.storefront', [
    'title' => 'Trung tâm Hỗ trợ & Liên hệ Kỹ thuật | ElecWeb HUIT',
    'canonical' => url('/support'),
])

@section('content')
<div class="ew-container py-5 space-y-6">
    <div>
        <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => __('ui.utility.support')]]" />
        <h1 class="mt-1 text-[#003366]">Trung tâm Hỗ trợ &amp; Tư vấn Kỹ thuật ElecWeb HUIT</h1>
        <p class="mt-1 text-[14px] text-[#4A5568]">
            Giải đáp câu hỏi thường gặp về đặt hàng BOM, hóa đơn VAT, đóng gói ESD và gửi yêu cầu tư vấn linh kiện thay thế.
        </p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 items-start">
        {{-- Left: 4 FAQ Accordion Groups --}}
        <div class="lg:col-span-7 space-y-4">
            @foreach ($faqGroups as $gIdx => $group)
                <section id="{{ $group['id'] }}" class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-2 scroll-mt-4">
                    <h2 class="text-[16px] font-semibold text-[#004A85]">{{ $group['title'] }}</h2>
                    <div class="divide-y divide-[#D0D7DE]">
                        @foreach ($group['items'] as $iIdx => $qa)
                            @php $accId = "ew-faq-{$gIdx}-{$iIdx}"; @endphp
                            <div class="py-1.5">
                                <button
                                    type="button"
                                    data-accordion-trigger
                                    aria-expanded="false"
                                    aria-controls="{{ $accId }}"
                                    class="flex min-h-[44px] w-full items-center justify-between gap-2 text-left text-[13.5px] font-semibold text-[#1A202C] hover:text-[#004A85] cursor-pointer"
                                >
                                    <span>{{ $qa['q'] }}</span>
                                    <x-icon name="chevron-down" size="16" data-accordion-chevron class="shrink-0 text-[#4A5568] transition-transform" />
                                </button>
                                <div id="{{ $accId }}" class="hidden pb-2 text-[13px] leading-[20px] text-[#4A5568]">
                                    {{ $qa['a'] }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        {{-- Right: Technical Support Request Form --}}
        <aside class="lg:col-span-5 rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#003366]">Gửi yêu cầu hỗ trợ kỹ thuật</h2>

            @if (session('status'))
                <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">
                    {{ session('status') }}
                </div>
            @endif

            <form method="POST" action="/support" data-submit-lock class="space-y-3.5">
                @csrf
                <x-input name="name" label="Họ và tên" :required="true" />
                <x-input name="email" type="email" label="Email liên hệ" :required="true" />
                <x-input name="mpn" label="Mã linh kiện MPN cần tư vấn (tùy chọn)" placeholder="VD: STM32F103C8T6" :mono="true" />
                <x-select
                    name="topic"
                    label="Chủ đề"
                    :required="true"
                    :options="[
                        'part_replacement' => 'Tư vấn linh kiện thay thế / Cross-Reference',
                        'bom_order' => 'Hỗ trợ đơn hàng & BOM',
                        'vat_b2b' => 'Hóa đơn VAT & Doanh nghiệp B2B',
                        'huit_lab' => 'Sinh viên & Phòng Lab HUIT',
                        'esd_rma' => 'Đóng gói ESD & Bảo hành RMA',
                    ]"
                />
                <div class="space-y-1">
                    <label for="ew-support-msg" class="block text-[13px] font-semibold text-[#1A202C]">
                        Nội dung yêu cầu <span class="text-[#B91C1C]" aria-hidden="true">*</span>
                    </label>
                    <textarea id="ew-support-msg" name="message" rows="4" required class="w-full rounded-[4px] border border-[#D0D7DE] p-2.5 text-[13.5px]">{{ old('message') }}</textarea>
                    @error('message')
                        <p class="text-[12px] text-[#B91C1C]" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <x-button type="submit" variant="primary" size="lg" full-width>
                    Gửi yêu cầu hỗ trợ
                </x-button>
            </form>
        </aside>
    </div>
</div>
@endsection
