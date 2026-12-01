@php
    $demoProducts = [
        [
            'mpn' => 'STM32F103C8T6',
            'sku' => 'EW-MCU-00103',
            'brand' => 'STMicroelectronics',
            'desc' => 'ARM Cortex-M3 32-bit MCU 72MHz 64KB Flash LQFP-48',
            'stock' => 1420,
            'price_excl' => 42000,
            'rohs' => true,
            'specs' => ['Package' => 'LQFP-48', 'Voltage' => '2.0–3.6V', 'Clock' => '72 MHz'],
        ],
        [
            'mpn' => 'ESP32-S3-WROOM-1-N16R8',
            'sku' => 'EW-IOT-032S3',
            'brand' => 'Espressif Systems',
            'desc' => 'Wi-Fi + BLE 5.0 Dual-Core MCU Module 16MB Flash 8MB PSRAM',
            'stock' => 28,
            'price_excl' => 118000,
            'rohs' => true,
            'specs' => ['Flash' => '16 MB', 'PSRAM' => '8 MB', 'RF' => '2.4 GHz'],
        ],
        [
            'mpn' => 'RC0805FR-0710KL',
            'sku' => 'EW-RES-080510K',
            'brand' => 'YAGEO',
            'desc' => 'Thick Film Resistor 10kΩ ±1% 1/8W 0805 SMD',
            'stock' => 0,
            'price_excl' => 250,
            'rohs' => true,
            'specs' => ['Value' => '10 kΩ', 'Tol.' => '±1%', 'Power' => '0.125 W'],
        ],
    ];

    $demoCheckoutItems = [
        ['mpn' => 'STM32F103C8T6', 'name' => 'ARM Cortex-M3 LQFP-48', 'qty' => 10, 'line_total' => 385000],
        ['mpn' => 'ESP32-S3-WROOM-1-N16R8', 'name' => 'Wi-Fi + BLE 5.0 Module', 'qty' => 2, 'line_total' => 236000],
    ];
@endphp

@extends('layouts.storefront', [
    'title' => 'UI Kit Showcase (Demo) | ElecWeb HUIT',
    'noindex' => true,
    'cartCount' => 3,
])

@section('content')
<div class="ew-container py-5 space-y-6">
    {{-- Disclaimer Banner --}}
    <div role="note" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between rounded-[6px] border border-[#0070C0]/40 bg-[#EBF3FA] px-4 py-3 text-[13px] text-[#003366]">
        <div class="flex items-start gap-2.5">
            <x-icon name="info" size="18" class="mt-0.5 text-[#004A85]" />
            <div>
                <strong>Trang UI Kit Showcase (Dữ liệu minh họa — GĐ 2):</strong>
                Toàn bộ dữ liệu linh kiện, tồn kho và giá dưới đây là <em>fake demo</em> để kiểm tra Design System, Responsive và Accessibility; chưa kết nối CSDL hay nghiệp vụ backend.
            </div>
        </div>
        <x-badge variant="info">Phase 2 UI Kit</x-badge>
    </div>

    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => 'UI Kit Showcase']]" />
            <h1 class="mt-1 text-[#003366]">ElecWeb HUIT — Design System &amp; Component Showcase</h1>
            <p class="mt-1 text-[14px] text-[#4A5568]">
                Chuẩn công nghiệp Mouser UK · Container <span class="ew-mono">1440px</span> · Body <span class="ew-mono">14px</span> · Table <span class="ew-mono">13px</span> · Thử bật/tắt <strong>VAT</strong> trên Utility Bar để xem giá cập nhật tức thì.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-button variant="outline" size="md" data-drawer-open="ew-demo-filter-drawer" aria-controls="ew-demo-filter-drawer" aria-expanded="false">
                <x-icon name="filter" size="15" />
                Mở Filter Drawer
            </x-button>
            <x-button variant="primary" size="md" data-modal-open="ew-demo-modal" aria-controls="ew-demo-modal" aria-expanded="false">
                Mở Modal (Focus Trap)
            </x-button>
        </div>
    </div>

    {{-- 1. Tokens & Typography --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-4">
        <h2 class="text-[#004A85]">1. Bảng màu &amp; Typography</h2>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6 text-[12px]">
            <div class="rounded-[4px] border border-[#D0D7DE] overflow-hidden">
                <div class="h-10 bg-[#004A85]"></div>
                <div class="p-2"><div class="font-semibold">Primary</div><div class="ew-mono text-[#4A5568]">#004A85</div></div>
            </div>
            <div class="rounded-[4px] border border-[#D0D7DE] overflow-hidden">
                <div class="h-10 bg-[#003366]"></div>
                <div class="p-2"><div class="font-semibold">Primary Dark</div><div class="ew-mono text-[#4A5568]">#003366</div></div>
            </div>
            <div class="rounded-[4px] border border-[#D0D7DE] overflow-hidden">
                <div class="h-10 bg-[#0070C0]"></div>
                <div class="p-2"><div class="font-semibold">Accent Blue</div><div class="ew-mono text-[#4A5568]">#0070C0</div></div>
            </div>
            <div class="rounded-[4px] border border-[#D0D7DE] overflow-hidden">
                <div class="h-10 bg-[#008037]"></div>
                <div class="p-2"><div class="font-semibold">CTA Buy</div><div class="ew-mono text-[#4A5568]">#008037</div></div>
            </div>
            <div class="rounded-[4px] border border-[#D0D7DE] overflow-hidden">
                <div class="h-10 bg-[#E66E00]"></div>
                <div class="p-2"><div class="font-semibold">Highlight BOM</div><div class="ew-mono text-[#4A5568]">#E66E00</div></div>
            </div>
            <div class="rounded-[4px] border border-[#D0D7DE] overflow-hidden">
                <div class="h-10 bg-[#F4F6F9] border-b border-[#D0D7DE]"></div>
                <div class="p-2"><div class="font-semibold">Surface Subtle</div><div class="ew-mono text-[#4A5568]">#F4F6F9</div></div>
            </div>
        </div>
    </section>

    {{-- 2. Buttons, Badges & Toasts --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-4">
        <h2 class="text-[#004A85]">2. Buttons, Status Badges &amp; Toast Notifications</h2>

        <div class="flex flex-wrap items-center gap-2">
            <x-button variant="primary">Primary (36px)</x-button>
            <x-button variant="cta">CTA Mua ngay</x-button>
            <x-button variant="highlight">Highlight BOM</x-button>
            <x-button variant="secondary">Secondary</x-button>
            <x-button variant="outline">Outline</x-button>
            <x-button variant="danger">Danger</x-button>
            <x-button variant="ghost">Ghost</x-button>
            <x-button variant="primary" size="sm">Compact 30px</x-button>
            <x-button variant="cta" size="lg">Large 44px</x-button>
            <x-button variant="primary" :loading="true">Đang xử lý</x-button>
            <x-button variant="outline" :disabled="true">Disabled</x-button>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t border-[#D0D7DE] pt-3">
            <x-badge variant="in-stock">1,420 Còn hàng</x-badge>
            <x-badge variant="warn">28 Tồn thấp</x-badge>
            <x-badge variant="out-of-stock">Hết hàng / EOL</x-badge>
            <x-badge variant="rohs" icon="shield">RoHS Compliant</x-badge>
            <x-badge variant="new">Sản phẩm mới</x-badge>
            <x-badge variant="info">Đang giao</x-badge>
            <x-badge variant="neutral">Cut Tape (CT)</x-badge>
        </div>

        <div class="flex flex-wrap items-center gap-2 border-t border-[#D0D7DE] pt-3">
            <span class="text-[13px] font-semibold text-[#4A5568]">Thử Toast:</span>
            <x-button variant="outline" size="sm" data-toast-trigger data-toast-type="success" data-toast-title="Thành công" data-toast-message="Đã thêm STM32F103C8T6 (demo) vào danh sách.">Success Toast</x-button>
            <x-button variant="outline" size="sm" data-toast-trigger data-toast-type="warning" data-toast-title="Cảnh báo tồn kho" data-toast-message="ESP32-S3 chỉ còn 28 sản phẩm (demo).">Warning Toast</x-button>
            <x-button variant="outline" size="sm" data-toast-trigger data-toast-type="error" data-toast-title="Lỗi kết nối" data-toast-message="Toast lỗi không tự ẩn cho đến khi người dùng đóng.">Error Toast</x-button>
            <x-button variant="outline" size="sm" data-toast-trigger data-toast-type="info" data-toast-title="Thông tin" data-toast-message="Giá đã đồng bộ theo chế độ VAT toàn cục.">Info Toast</x-button>
        </div>
    </section>

    {{-- 3. Forms & Validation --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-4">
        <h2 class="text-[#004A85]">3. Form Inputs &amp; Inline Validation</h2>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <x-input name="demo_mpn" label="Mã linh kiện (MPN)" value="STM32F103C8T6" :mono="true" :required="true" hint="Sử dụng font monospace + tabular-nums." />
            <x-input name="demo_password" type="password" label="Mật khẩu (có hiện/ẩn)" value="Huit@2026" :required="true" />
            <x-input name="demo_error" label="Email HUIT (ví dụ lỗi)" value="invalid-email" :required="true" error="Vui lòng nhập đúng định dạng email (@huit.edu.vn hoặc email cá nhân)." />
            <x-select name="demo_pack" label="Quy cách đóng gói" :options="['ct' => 'Cut Tape (CT)', 'tr' => 'Tape & Reel (TR)', 'tray' => 'Tray']" selected="ct" />
            <div class="flex flex-col justify-end gap-1">
                <x-checkbox name="demo_rohs" label="Chỉ hiện linh kiện tuân thủ RoHS" :checked="true" />
                <x-checkbox name="demo_vat" label="Yêu cầu xuất hóa đơn VAT doanh nghiệp" />
            </div>
        </div>
    </section>

    {{-- 4. Responsive Catalog: Desktop High-Density Table + Mobile Compact Cards --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-[#004A85]">4. Bảng kỹ thuật Desktop &amp; Compact Cards Mobile (&lt; 768px)</h2>
                <p class="text-[13px] text-[#4A5568]">Cột MPN cố định trái khi cuộn ngang bảng; tự động chuyển thành Compact Engineering Card trên mobile.</p>
            </div>
            <x-button variant="outline" size="sm" data-drawer-open="ew-demo-filter-drawer" aria-controls="ew-demo-filter-drawer" aria-expanded="false">
                <x-icon name="filter" size="14" />
                Bộ lọc Parametric (3)
            </x-button>
        </div>

        {{-- Mobile Compact Engineering Cards (< 768px) --}}
        <div class="space-y-3 md:hidden">
            @foreach ($demoProducts as $p)
                <x-compact-product-card
                    :mpn="$p['mpn']"
                    :sku="$p['sku']"
                    :brand="$p['brand']"
                    :description="$p['desc']"
                    :stock="$p['stock']"
                    :price-excl="$p['price_excl']"
                    :specs="$p['specs']"
                    :rohs="$p['rohs']"
                    datasheet-url="#datasheet-demo"
                />
            @endforeach
        </div>

        {{-- Desktop/Tablet High-Density Table (>= 768px) --}}
        <div class="hidden md:block">
            <x-table :sticky-first-col="true" caption="Danh sách linh kiện minh họa ElecWeb HUIT">
                <x-slot:head>
                    <tr>
                        <th class="min-w-[220px]">MPN / ElecWeb SKU</th>
                        <th>Hãng sản xuất</th>
                        <th class="min-w-[220px]">Mô tả kỹ thuật</th>
                        <th>Datasheet</th>
                        <th>Tồn kho</th>
                        <th class="text-right">Đơn giá (1+)</th>
                        <th class="text-right">Thao tác</th>
                    </tr>
                </x-slot:head>

                @foreach ($demoProducts as $p)
                    @php
                        $sv = $p['stock'] > 50 ? 'in-stock' : ($p['stock'] > 0 ? 'warn' : 'out-of-stock');
                    @endphp
                    <tr>
                        <td>
                            <div class="flex items-center gap-1.5">
                                <a href="#pdp-demo" class="ew-mono font-bold text-[#0070C0] hover:underline">{{ $p['mpn'] }}</a>
                                <button type="button" data-copy="{{ $p['mpn'] }}" aria-label="Copy {{ $p['mpn'] }}" class="inline-flex h-6 w-6 items-center justify-center rounded-[2px] text-[#4A5568] hover:bg-[#F4F6F9]">
                                    <x-icon name="copy" size="13" />
                                </button>
                            </div>
                            <div class="ew-mono text-[11.5px] text-[#4A5568]">{{ $p['sku'] }}</div>
                        </td>
                        <td class="whitespace-nowrap">{{ $p['brand'] }}</td>
                        <td>{{ $p['desc'] }}</td>
                        <td>
                            <a href="#datasheet-demo" class="inline-flex items-center gap-1 text-[#B91C1C] hover:underline">
                                <x-icon name="pdf" size="15" />
                                <span>PDF</span>
                            </a>
                        </td>
                        <td>
                            <x-badge :variant="$sv">
                                {{ $p['stock'] > 0 ? number_format($p['stock']) : 'Hết hàng' }}
                            </x-badge>
                        </td>
                        <td class="text-right">
                            <x-price :amount-excl="$p['price_excl']" show-vat-label class="font-semibold text-[#1A202C]" />
                        </td>
                        <td class="text-right whitespace-nowrap">
                            <x-button variant="cta" size="sm" :disabled="$p['stock'] <= 0">Mua</x-button>
                        </td>
                    </tr>
                @endforeach
            </x-table>

            <x-pagination :current-page="1" :last-page="6" :total="142" :per-page="25" base-url="/ui-kit" class="rounded-b-[4px] border-x border-b border-[#D0D7DE]" />
        </div>
    </section>

    {{-- 5. PDP Buy Box & Checkout Accordion Summary --}}
    <section class="grid grid-cols-1 gap-5 lg:grid-cols-12">
        <div class="lg:col-span-6 space-y-2">
            <h2 class="text-[#004A85]">5. PDP Buy Box (Tier Pricing + VAT Sync)</h2>
            <p class="text-[13px] text-[#4A5568]">Thử thay đổi số lượng (1, 10, 50, 100) để xem bậc giá tự động highlight.</p>
            <x-pdp-buy-box
                :demo-only="true"
                :stock="1240"
                :tiers="[
                    ['min' => 1, 'price_excl' => 42000],
                    ['min' => 10, 'price_excl' => 38500],
                    ['min' => 50, 'price_excl' => 35000],
                    ['min' => 100, 'price_excl' => 32000],
                ]"
            />
        </div>

        <div class="lg:col-span-6 space-y-2">
            <h2 class="text-[#004A85]">6. Checkout Summary Accordion (Mobile/Tablet)</h2>
            <p class="text-[13px] text-[#4A5568]">Thu gọn thành Accordion trên &lt; 1024px và cố định bên phải trên Desktop.</p>
            <x-checkout-summary-accordion
                id="ew-demo-checkout-summary"
                :items="$demoCheckoutItems"
                :subtotal-excl="621000"
                :discount="30000"
                :vat-amount="59100"
                :shipping="0"
                :total="650100"
            >
                <x-button variant="cta" size="lg" full-width data-toast-trigger data-toast-type="info" data-toast-title="Demo Checkout" data-toast-message="Nút minh họa UI — luồng đặt hàng thật được triển khai ở GĐ 4.">
                    Đặt hàng &amp; Thanh toán (Demo)
                </x-button>
            </x-checkout-summary-accordion>
        </div>
    </section>

    {{-- 7. Loading Skeletons & Empty State --}}
    <section class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <h2 class="text-[#004A85]">7. Loading Skeletons (Chống CLS)</h2>
            <x-skeleton variant="table-row" :count="3" />
        </div>

        <div class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <h2 class="text-[#004A85]">8. Empty State chuẩn kỹ thuật</h2>
            <x-empty-state
                icon="search"
                title="Không tìm thấy linh kiện khớp 5 bộ lọc"
                description="Không có mã MPN nào đáp ứng đồng thời tất cả điều kiện tham số hiện tại."
                hint="Gợi ý: thử bỏ tiêu chí 'Sai số ±0.1%' hoặc mở rộng dải điện áp."
            >
                <x-button variant="primary" size="sm">Đặt lại bộ lọc</x-button>
                <x-button variant="outline" size="sm">Gửi yêu cầu tìm hộ</x-button>
            </x-empty-state>
        </div>
    </section>
</div>

{{-- Demo Modal (Focus Trap + ESC + Restored Focus) --}}
<x-modal id="ew-demo-modal" title="Xác nhận thông số kỹ thuật (Demo Modal)" size="md">
    <p class="text-[#4A5568]">
        Hộp thoại này kiểm chứng <strong>focus trap</strong> bằng phím <kbd class="ew-mono rounded border border-[#D0D7DE] bg-[#F4F6F9] px-1">Tab</kbd>, đóng bằng <kbd class="ew-mono rounded border border-[#D0D7DE] bg-[#F4F6F9] px-1">Esc</kbd>, khóa cuộn nền và khôi phục focus về nút mở sau khi đóng.
    </p>
    <div class="mt-4">
        <x-input name="modal_designator" label="Ký hiệu mạch (Designator)" placeholder="VD: U1, R1-R10" :mono="true" />
    </div>
    <x-slot:footer>
        <x-button variant="outline" data-overlay-close="ew-demo-modal">{{ __('ui.actions.cancel') }}</x-button>
        <x-button variant="cta" data-overlay-close="ew-demo-modal">{{ __('ui.actions.confirm') }}</x-button>
    </x-slot:footer>
</x-modal>

{{-- Demo Slide-over Filter Drawer --}}
<x-drawer id="ew-demo-filter-drawer" title="Bộ lọc Parametric (Demo)" side="right">
    <div class="space-y-4">
        <x-input name="drawer_brand_search" label="Tìm nhà sản xuất" placeholder="VD: STMicroelectronics, TI..." />
        <div class="space-y-1">
            <div class="text-[13px] font-semibold text-[#1A202C]">Trạng thái &amp; Tuân thủ</div>
            <x-checkbox name="f_instock" label="Chỉ hiện còn hàng (1,240)" :checked="true" />
            <x-checkbox name="f_rohs" label="Tuân thủ RoHS (1,180)" :checked="true" />
            <x-checkbox name="f_ct" label="Hỗ trợ Cut Tape (980)" />
        </div>
    </div>
    <x-slot:footer>
        <div class="flex gap-2">
            <x-button variant="outline" full-width data-overlay-close="ew-demo-filter-drawer">{{ __('ui.actions.reset_filters') }}</x-button>
            <x-button variant="primary" full-width data-overlay-close="ew-demo-filter-drawer">{{ __('ui.actions.apply_filters') }} (142)</x-button>
        </div>
    </x-slot:footer>
</x-drawer>
@endsection
