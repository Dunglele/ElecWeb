@php
    $rootCategories = $rootCategories ?? collect();
    $featuredProducts = $featuredProducts ?? collect();
    $brands = $brands ?? collect();
    $cmsCarouselSlides = is_array($cmsCarouselSlides ?? null) ? array_values($cmsCarouselSlides) : [];
    $cmsGuides = is_array($cmsGuides ?? null) ? array_values($cmsGuides) : [];
    $displayStoreName = ! empty($storeName) ? (string) $storeName : 'ElecWeb HUIT';

    $safeHref = static function (?string $raw, string $fallback = '/search'): string {
        $u = trim((string) ($raw ?? ''));
        if ($u === '') {
            return $fallback;
        }
        if (str_starts_with($u, '/') && ! str_starts_with($u, '//')) {
            return $u;
        }
        $scheme = strtolower((string) parse_url($u, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? $u : $fallback;
    };

    $hasCmsCarousel = count($cmsCarouselSlides) > 0;
    $curatedDotLabels = ['Catalog & Parametric', 'Công cụ BOM', 'Công cụ Kỹ thuật & HUIT'];
    $carouselDotLabels = $hasCmsCarousel
        ? array_map(static fn (array $s): string => (string) ($s['title'] ?? 'Slide'), $cmsCarouselSlides)
        : $curatedDotLabels;

    $categoryUrl = function ($cat, $parent = null): string {
        if ($parent && filled($parent->slug)) {
            return '/c/' . rawurlencode((string) $parent->slug) . '/' . rawurlencode((string) $cat->slug);
        }
        return '/c/' . rawurlencode((string) $cat->slug);
    };

    $productUrl = function ($product): string {
        $brandSlug = $product->brand->slug ?? 'generic';
        return '/p/' . rawurlencode((string) $brandSlug)
            . '/' . rawurlencode((string) $product->mpn)
            . '/' . rawurlencode((string) $product->elecweb_sku);
    };

    $resolveDatasheet = function ($product): ?string {
        $docs = $product->relationLoaded('documents') ? $product->documents : collect();
        $ds = $docs->first(fn ($d) => strtolower((string) ($d->doc_type ?? '')) === 'datasheet') ?? $docs->first();
        if (! $ds) {
            return null;
        }
        return filled($ds->external_url) ? $ds->external_url : (filled($ds->file_path) ? $ds->file_path : null);
    };
@endphp

@extends('layouts.storefront', [
    'title' => $displayStoreName . ' — Phân phối Linh kiện Điện tử & Kỹ thuật',
    'canonical' => (is_array($seo ?? null) && ! empty($seo['canonical'])) ? $seo['canonical'] : ($canonical ?? url('/')),
    'seo' => $seo ?? null,
    'jsonLd' => $jsonLd ?? null,
])

@section('content')
<div class="ew-container py-5 space-y-6">
    {{-- 0. Technical Highlights Carousel (above Compact Technical Hero; CMS priority with 3 curated fallback slides, zero CLS grid, no autoplay) --}}
    <section
        data-carousel
        aria-roledescription="carousel"
        aria-label="Điểm nổi bật kỹ thuật {{ $displayStoreName }}"
        tabindex="0"
        class="rounded-[6px] border border-[#D0D7DE] bg-white overflow-hidden"
    >
        <div class="sr-only" aria-live="polite" data-carousel-live></div>

        <div data-carousel-viewport class="relative grid grid-cols-1">
            @if ($hasCmsCarousel)
                @foreach ($cmsCarouselSlides as $idx => $slide)
                    @php
                        $isFirst = $idx === 0;
                        $sTitle = (string) ($slide['title'] ?? 'Điểm nổi bật kỹ thuật');
                        $sSummary = (string) ($slide['summary'] ?? '');
                        $sBadge = trim((string) ($slide['badge_label'] ?? '')) ?: $displayStoreName;
                        $sLink = $safeHref($slide['link_url'] ?? ($slide['link'] ?? '/search'), '/search');
                        $sCtaLabel = trim((string) ($slide['cta_label'] ?? '')) ?: 'Xem chi tiết →';
                        $sSecLabel = trim((string) ($slide['secondary_cta_label'] ?? ''));
                        $sSecUrl = ! empty($slide['secondary_cta_url']) ? $safeHref((string) $slide['secondary_cta_url'], '') : '';
                        $sDesktopImg = $slide['desktop_image'] ?? ($slide['image'] ?? ($slide['image_path'] ?? null));
                        $sDesktopSrcset = ! empty($slide['desktop_srcset']) ? (string) $slide['desktop_srcset'] : null;
                        $sMobileImg = $slide['mobile_image'] ?? $sDesktopImg;
                        $sMobileSrcset = ! empty($slide['mobile_srcset']) ? (string) $slide['mobile_srcset'] : null;
                        $sAlt = trim((string) ($slide['alt'] ?? '')) ?: $sTitle;
                        $sFocal = trim((string) ($slide['focal_point'] ?? '')) ?: 'center';
                        $sWidth = (int) ($slide['width'] ?? 320);
                        $sHeight = (int) ($slide['height'] ?? 180);
                    @endphp
                    <div
                        data-carousel-slide
                        data-slide-title="{{ $sTitle }}"
                        aria-hidden="{{ $isFirst ? 'false' : 'true' }}"
                        @if (! $isFirst) inert @endif
                        class="ew-carousel-fade col-start-1 row-start-1 {{ $isFirst ? 'visible opacity-100 pointer-events-auto z-10' : 'invisible opacity-0 pointer-events-none z-0' }} grid grid-cols-1 items-center gap-4 bg-gradient-to-r from-[#F4F6F9] via-white to-[#EBF3FA] p-5 sm:p-7 lg:grid-cols-12"
                    >
                        <div class="lg:col-span-8 space-y-2.5">
                            <span class="inline-flex items-center gap-1.5 rounded-[2px] border border-[#0070C0]/30 bg-[#EBF3FA] px-2 py-0.5 text-[11.5px] font-semibold uppercase tracking-wide text-[#004A85]">
                                {{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }} / {{ str_pad((string) count($cmsCarouselSlides), 2, '0', STR_PAD_LEFT) }} · {{ $sBadge }}
                            </span>
                            <h2 class="text-[20px] leading-[27px] sm:text-[22px] sm:leading-[30px] font-bold text-[#003366]">
                                {{ $sTitle }}
                            </h2>
                            @if ($sSummary !== '')
                                <p class="max-w-2xl text-[13.5px] leading-[20px] text-[#4A5568]">
                                    {{ $sSummary }}
                                </p>
                            @endif
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <x-button :href="$sLink" variant="primary" size="md">{{ $sCtaLabel }}</x-button>
                                @if ($sSecLabel !== '' && $sSecUrl !== '')
                                    <x-button :href="$sSecUrl" variant="outline" size="md">{{ $sSecLabel }}</x-button>
                                @endif
                            </div>
                        </div>
                        <div class="lg:col-span-4 flex items-center justify-center">
                            @if ($sDesktopImg)
                                <picture class="block w-full max-w-[320px] overflow-hidden rounded-[6px] border border-[#D0D7DE] bg-white aspect-[16/9]">
                                    @if ($sMobileSrcset || ($sMobileImg && $sMobileImg !== $sDesktopImg))
                                        <source media="(max-width: 767px)" srcset="{{ $sMobileSrcset ?: $sMobileImg }}">
                                    @endif
                                    <img
                                        src="{{ $sDesktopImg }}"
                                        @if ($sDesktopSrcset) srcset="{{ $sDesktopSrcset }}" sizes="(min-width: 1024px) 320px, 100vw" @endif
                                        alt="{{ $sAlt }}"
                                        width="{{ $sWidth > 0 ? $sWidth : 320 }}"
                                        height="{{ $sHeight > 0 ? $sHeight : 180 }}"
                                        loading="{{ $isFirst ? 'eager' : 'lazy' }}"
                                        decoding="async"
                                        style="object-position: {{ $sFocal }};"
                                        class="h-full w-full object-cover"
                                    >
                                </picture>
                            @else
                                <div class="hidden lg:flex h-[140px] w-full max-w-[220px] items-center justify-center rounded-[6px] border border-[#D0D7DE] bg-white p-3 text-center text-[12px] font-semibold text-[#004A85]" aria-hidden="true">
                                    {{ $displayStoreName }} · Technical Highlight
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            @else
                {{-- Curated Fallback Slide 1: Parametric Catalog & MPN Search --}}
            <div
                data-carousel-slide
                data-slide-title="Tra cứu Mã Linh kiện (MPN) & Lọc Tham số Số học"
                aria-hidden="false"
                class="ew-carousel-fade col-start-1 row-start-1 visible opacity-100 pointer-events-auto z-10 grid grid-cols-1 items-center gap-4 bg-gradient-to-r from-[#F4F6F9] via-white to-[#EBF3FA] p-5 sm:p-7 lg:grid-cols-12"
            >
                <div class="lg:col-span-8 space-y-2.5">
                    <span class="inline-flex items-center gap-1.5 rounded-[2px] border border-[#0070C0]/30 bg-[#EBF3FA] px-2 py-0.5 text-[11.5px] font-semibold uppercase tracking-wide text-[#004A85]">
                        01 / 03 · Catalog &amp; Parametric Search
                    </span>
                    <h2 class="text-[20px] leading-[27px] sm:text-[22px] sm:leading-[30px] font-bold text-[#003366]">
                        Tra cứu Mã Linh kiện (MPN) &amp; Lọc Tham số Số học
                    </h2>
                    <p class="max-w-2xl text-[13.5px] leading-[20px] text-[#4A5568]">
                        Lọc đa tiêu chí theo điện áp, dòng điện, kiểu chân (Package), RoHS và tồn kho thực tế; hỗ trợ tìm một phần mã MPN và xem bảng giá bậc thang minh bạch theo VAT.
                    </p>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <x-button href="/search" variant="primary" size="md">Mở Tra cứu Linh kiện</x-button>
                        <x-button href="/c/semiconductors-mcu" variant="outline" size="md">Bán dẫn &amp; MCU →</x-button>
                    </div>
                </div>
                <div class="hidden lg:col-span-4 lg:flex items-center justify-center" aria-hidden="true">
                    <svg viewBox="0 0 220 140" width="220" height="140" class="w-full max-w-[220px] h-auto">
                        <rect x="10" y="10" width="200" height="120" rx="6" fill="#FFFFFF" stroke="#D0D7DE" />
                        <rect x="24" y="24" width="172" height="22" rx="3" fill="#EBF3FA" stroke="#0070C0" stroke-width="1.2" />
                        <text x="34" y="39" font-family="monospace" font-size="11" font-weight="700" fill="#004A85">STM32F103 / ESP32-S3</text>
                        <rect x="24" y="56" width="52" height="24" rx="3" fill="#F4F6F9" stroke="#D0D7DE" />
                        <rect x="84" y="56" width="52" height="24" rx="3" fill="#F4F6F9" stroke="#D0D7DE" />
                        <rect x="144" y="56" width="52" height="24" rx="3" fill="#E8F5E9" stroke="#157347" />
                        <text x="50" y="72" text-anchor="middle" font-family="monospace" font-size="10" fill="#1A202C">3.3V</text>
                        <text x="110" y="72" text-anchor="middle" font-family="monospace" font-size="10" fill="#1A202C">LQFP</text>
                        <text x="170" y="72" text-anchor="middle" font-family="monospace" font-size="10" font-weight="700" fill="#157347">RoHS</text>
                        <rect x="24" y="92" width="172" height="24" rx="3" fill="#004A85" />
                        <text x="110" y="108" text-anchor="middle" font-family="sans-serif" font-size="11" font-weight="600" fill="#FFFFFF">Parametric Filter Matrix</text>
                    </svg>
                </div>
            </div>

            {{-- Slide 2: BOM Import & Matching --}}
            <div
                data-carousel-slide
                data-slide-title="Công cụ Nhập & Đối khớp BOM (CSV / XLSX)"
                aria-hidden="true"
                inert
                class="ew-carousel-fade col-start-1 row-start-1 invisible opacity-0 pointer-events-none z-0 grid grid-cols-1 items-center gap-4 bg-gradient-to-r from-[#FFF7ED] via-white to-[#F4F6F9] p-5 sm:p-7 lg:grid-cols-12"
            >
                <div class="lg:col-span-8 space-y-2.5">
                    <span class="inline-flex items-center gap-1.5 rounded-[2px] border border-[#E66E00]/35 bg-[#FFF3E6] px-2 py-0.5 text-[11.5px] font-semibold uppercase tracking-wide text-[#9A3F00]">
                        02 / 03 · Bill of Materials (BOM)
                    </span>
                    <h2 class="text-[20px] leading-[27px] sm:text-[22px] sm:leading-[30px] font-bold text-[#003366]">
                        Nhập file BOM từ Altium, KiCad, EasyEDA &amp; Đẩy vào Giỏ hàng
                    </h2>
                    <p class="max-w-2xl text-[13.5px] leading-[20px] text-[#4A5568]">
                        Ánh xạ cột MPN, Số lượng, Designator, tự động đối khớp tồn kho thực tế, nhân hệ số số lượng mạch (× N board) và lưu dự án để chia sẻ chỉ đọc cho nhóm đồ án.
                    </p>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <x-button href="/bom" variant="highlight" size="md">Mở Công cụ BOM</x-button>
                        <x-button href="/compare" variant="outline" size="md">So sánh Linh kiện →</x-button>
                    </div>
                </div>
                <div class="hidden lg:col-span-4 lg:flex items-center justify-center" aria-hidden="true">
                    <svg viewBox="0 0 220 140" width="220" height="140" class="w-full max-w-[220px] h-auto">
                        <rect x="10" y="10" width="200" height="120" rx="6" fill="#FFFFFF" stroke="#D0D7DE" />
                        <rect x="24" y="24" width="172" height="20" rx="2" fill="#003366" />
                        <text x="32" y="38" font-family="monospace" font-size="10" font-weight="700" fill="#FFFFFF">MPN          QTY   DESIG</text>
                        <rect x="24" y="50" width="172" height="20" rx="2" fill="#E8F5E9" />
                        <text x="32" y="64" font-family="monospace" font-size="10" fill="#157347">STLINK-V3    2     U1-U2</text>
                        <rect x="24" y="76" width="172" height="20" rx="2" fill="#E8F5E9" />
                        <text x="32" y="90" font-family="monospace" font-size="10" fill="#157347">ESP32-C6     5     M1-M5</text>
                        <rect x="24" y="102" width="172" height="16" rx="2" fill="#FFF3E6" />
                        <text x="110" y="113" text-anchor="middle" font-family="sans-serif" font-size="9.5" font-weight="600" fill="#9A3F00">× N Board Multiplier Ready</text>
                    </svg>
                </div>
            </div>

            {{-- Slide 3: Engineering Calculators & HUIT Support --}}
            <div
                data-carousel-slide
                data-slide-title="Bộ Công cụ Tính toán Điện tử & Hỗ trợ HUIT"
                aria-hidden="true"
                inert
                class="ew-carousel-fade col-start-1 row-start-1 invisible opacity-0 pointer-events-none z-0 grid grid-cols-1 items-center gap-4 bg-gradient-to-r from-[#F0FDFA] via-white to-[#EBF3FA] p-5 sm:p-7 lg:grid-cols-12"
            >
                <div class="lg:col-span-8 space-y-2.5">
                    <span class="inline-flex items-center gap-1.5 rounded-[2px] border border-[#0F766E]/30 bg-[#CCFBF1]/60 px-2 py-0.5 text-[11.5px] font-semibold uppercase tracking-wide text-[#0F766E]">
                        03 / 03 · Engineering Tools &amp; HUIT Lab
                    </span>
                    <h2 class="text-[20px] leading-[27px] sm:text-[22px] sm:leading-[30px] font-bold text-[#003366]">
                        Bộ Công cụ Tính toán Điện tử Tức thì &amp; Chính sách Sinh viên HUIT
                    </h2>
                    <p class="max-w-2xl text-[13.5px] leading-[20px] text-[#4A5568]">
                        Tra vòng màu điện trở 4/5 vạch, tính điện trở hạn dòng LED, cầu phân áp, quy đổi tụ điện (pF/nF/µF) trực tiếp trên trình duyệt và xem hướng dẫn xác minh tài khoản HUIT.
                    </p>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <x-button href="/tools" variant="cta" size="md">Mở Bộ Công cụ Kỹ thuật</x-button>
                        <x-button href="/support#huit" variant="outline" size="md">Chính sách SV &amp; Lab HUIT →</x-button>
                    </div>
                </div>
                <div class="hidden lg:col-span-4 lg:flex items-center justify-center" aria-hidden="true">
                    <svg viewBox="0 0 220 140" width="220" height="140" class="w-full max-w-[220px] h-auto">
                        <rect x="10" y="10" width="200" height="120" rx="6" fill="#FFFFFF" stroke="#D0D7DE" />
                        <line x1="28" y1="62" x2="62" y2="62" stroke="#4A5568" stroke-width="2.5" />
                        <rect x="62" y="46" width="96" height="32" rx="6" fill="#FEF3C7" stroke="#B45309" stroke-width="1.5" />
                        <rect x="76" y="47" width="8" height="30" fill="#78350F" />
                        <rect x="94" y="47" width="8" height="30" fill="#1A202C" />
                        <rect x="112" y="47" width="8" height="30" fill="#E66E00" />
                        <rect x="136" y="47" width="8" height="30" fill="#B45309" />
                        <line x1="158" y1="62" x2="192" y2="62" stroke="#4A5568" stroke-width="2.5" />
                        <text x="110" y="106" text-anchor="middle" font-family="monospace" font-size="12" font-weight="700" fill="#004A85">10 kΩ ±1% · Vout · LED R</text>
                    </svg>
                </div>
            </div>
            @endif
        </div>

        {{-- Carousel Controls Bar (Prev / Dots / Next — all >= 44x44px touch targets) --}}
        <div data-carousel-controls class="flex items-center justify-between border-t border-[#D0D7DE] bg-[#F4F6F9] px-2 py-1">
            <button
                type="button"
                data-carousel-prev
                aria-label="Slide trước"
                class="inline-flex h-[44px] w-[44px] items-center justify-center rounded-[4px] text-[#004A85] hover:bg-[#EBF3FA] cursor-pointer"
            >
                <x-icon name="chevron-left" size="18" />
            </button>

            <div class="flex items-center gap-1" role="group" aria-label="Chọn slide">
                @foreach ($carouselDotLabels as $idx => $sLabel)
                    <button
                        type="button"
                        data-carousel-dot="{{ $idx }}"
                        aria-label="Chuyển tới slide {{ $idx + 1 }}: {{ $sLabel }}"
                        aria-pressed="{{ $idx === 0 ? 'true' : 'false' }}"
                        aria-current="{{ $idx === 0 ? 'true' : 'false' }}"
                        class="inline-flex h-[44px] min-w-[44px] items-center justify-center rounded-[4px] hover:bg-[#EBF3FA] cursor-pointer"
                    >
                        <span data-dot-pill class="h-2.5 rounded-full transition-all {{ $idx === 0 ? 'w-6 bg-[#004A85]' : 'w-2.5 bg-[#8C959F]/60' }}"></span>
                    </button>
                @endforeach
            </div>

            <button
                type="button"
                data-carousel-next
                aria-label="Slide tiếp theo"
                class="inline-flex h-[44px] w-[44px] items-center justify-center rounded-[4px] text-[#004A85] hover:bg-[#EBF3FA] cursor-pointer"
            >
                <x-icon name="chevron-right" size="18" />
            </button>
        </div>
    </section>

    {{-- 1. Compact Technical Hero (70% Banner / 30% Quick Actions) --}}
    <section class="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div class="lg:col-span-8 flex flex-col justify-between rounded-[6px] border border-[#003366] bg-[#003366] p-5 sm:p-7 text-white">
            <div class="space-y-3">
                <span class="inline-block rounded-[2px] bg-[#0070C0] px-2.5 py-0.5 text-[11.5px] font-semibold uppercase tracking-wide">
                    ElecWeb HUIT · Tra cứu chuẩn kỹ thuật
                </span>
                <h1 class="text-[22px] leading-[30px] sm:text-[26px] sm:leading-[34px] text-white">
                    Linh kiện điện tử, bán dẫn &amp; thiết bị kỹ thuật cho Kỹ sư, Doanh nghiệp &amp; Sinh viên HUIT
                </h1>
                <p class="max-w-2xl text-[14px] leading-[21px] text-white/85">
                    Tìm nhanh theo mã linh kiện (MPN), lọc thông số điện tử số học, xem bảng giá bậc thang minh bạch theo chế độ VAT và tải tài liệu Datasheet trực tiếp.
                </p>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-2.5">
                <x-button href="/search" variant="cta" size="lg">
                    <x-icon name="search" size="16" />
                    Tra cứu linh kiện ngay
                </x-button>
                <x-button href="/brands" variant="outline" size="lg" class="border-white/30 bg-white/10 text-white hover:bg-white/20 hover:border-white/50">
                    Danh mục Nhà sản xuất A–Z
                </x-button>
            </div>
        </div>

        <aside class="lg:col-span-4 rounded-[6px] border border-[#D0D7DE] bg-white p-4 flex flex-col justify-between">
            <div>
                <h2 class="text-[15px] font-semibold text-[#004A85] border-b border-[#D0D7DE] pb-2">
                    Thao tác nhanh
                </h2>
                <ul class="mt-2.5 divide-y divide-[#D0D7DE]">
                    <li>
                        <a href="/bom" class="flex min-h-[44px] items-center justify-between gap-2 py-2 text-[13.5px] font-medium text-[#1A202C] hover:text-[#004A85]">
                            <span class="flex items-center gap-2"><x-icon name="bom" size="16" class="text-[#E66E00]" />Nhập danh sách BOM (CSV/XLSX)</span>
                            <x-icon name="chevron-right" size="15" class="text-[#8C959F]" />
                        </a>
                    </li>
                    <li>
                        <a href="/track-order" class="flex min-h-[44px] items-center justify-between gap-2 py-2 text-[13.5px] font-medium text-[#1A202C] hover:text-[#004A85]">
                            <span class="flex items-center gap-2"><x-icon name="truck" size="16" class="text-[#004A85]" />Tra cứu trạng thái đơn hàng</span>
                            <x-icon name="chevron-right" size="15" class="text-[#8C959F]" />
                        </a>
                    </li>
                    <li>
                        <a href="/register" class="flex min-h-[44px] items-center justify-between gap-2 py-2 text-[13.5px] font-medium text-[#1A202C] hover:text-[#004A85]">
                            <span class="flex items-center gap-2"><x-icon name="user" size="16" class="text-[#0070C0]" />Đăng ký tài khoản Sinh viên / Lab HUIT</span>
                            <x-icon name="chevron-right" size="15" class="text-[#8C959F]" />
                        </a>
                    </li>
                    <li>
                        <a href="/support" class="flex min-h-[44px] items-center justify-between gap-2 py-2 text-[13.5px] font-medium text-[#1A202C] hover:text-[#004A85]">
                            <span class="flex items-center gap-2"><x-icon name="file-text" size="16" class="text-[#0F766E]" />Hỗ trợ kỹ thuật &amp; Hóa đơn VAT B2B</span>
                            <x-icon name="chevron-right" size="15" class="text-[#8C959F]" />
                        </a>
                    </li>
                </ul>
            </div>
        </aside>
    </section>

    {{-- 2. 8 Root Categories Grid (4 cols Desktop / 2 cols Mobile) --}}
    <section class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-[#003366]">Danh mục Linh kiện Chính</h2>
            <a href="/search" class="text-[13px] font-semibold text-[#0070C0] hover:underline">
                Xem toàn bộ sản phẩm →
            </a>
        </div>

        @if ($rootCategories->isEmpty())
            <x-empty-state
                icon="layers"
                title="Chưa có dữ liệu danh mục"
                description="Danh mục linh kiện sẽ hiển thị ngay khi dữ liệu catalog được nạp."
            />
        @else
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ($rootCategories as $root)
                    @php
                        $children = $root->relationLoaded('children') ? $root->children : collect();
                    @endphp
                    <article class="flex flex-col justify-between rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 hover:border-[#0070C0] transition-colors">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="text-[14.5px] leading-[20px] font-semibold text-[#004A85]">
                                    <a href="{{ $categoryUrl($root) }}" class="hover:underline">
                                        {{ $root->name }}
                                    </a>
                                </h3>
                                @if (isset($root->products_count))
                                    <span class="ew-mono shrink-0 rounded-[2px] bg-[#F4F6F9] px-1.5 py-0.5 text-[11px] text-[#4A5568]">
                                        {{ number_format((int) $root->products_count) }}
                                    </span>
                                @endif
                            </div>

                            @if (filled($root->description))
                                <p class="mt-1 hidden sm:block text-[12.5px] leading-[17px] text-[#4A5568] line-clamp-2">
                                    {{ $root->description }}
                                </p>
                            @endif

                            @if ($children->isNotEmpty())
                                <ul class="mt-2.5 space-y-1 border-t border-[#D0D7DE]/70 pt-2 text-[12.5px]">
                                    @foreach ($children->take(4) as $child)
                                        <li>
                                            <a href="{{ $categoryUrl($child, $root) }}" class="text-[#1A202C] hover:text-[#0070C0] hover:underline">
                                                {{ $child->name }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        <div class="mt-3 pt-2 border-t border-[#D0D7DE]/60">
                            <a href="{{ $categoryUrl($root) }}" class="text-[12px] font-semibold text-[#0070C0] hover:underline">
                                Lọc thông số →
                            </a>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- 3. Featured / Newest Products (4 cols Desktop) --}}
    <section class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-[#003366]">Sản phẩm nổi bật &amp; Linh kiện mới</h2>
            <a href="/search?sort=newest" class="text-[13px] font-semibold text-[#0070C0] hover:underline">
                Xem sản phẩm mới nhất →
            </a>
        </div>

        @if ($featuredProducts->isEmpty())
            <x-empty-state
                icon="cpu"
                title="Chưa có sản phẩm nổi bật"
                description="Danh sách linh kiện nổi bật sẽ xuất hiện khi dữ liệu sản phẩm được cập nhật."
            />
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($featuredProducts as $product)
                    @php
                        $pUrl = $productUrl($product);
                        $img = filled($product->image_path) ? $product->image_path : '/images/component-placeholder.svg';
                        $avail = (int) ($product->inventoryBalance->available ?? 0);
                        $stockVar = $avail > 50 ? 'in-stock' : ($avail > 0 ? 'warn' : 'out-of-stock');
                        $tiers = $product->relationLoaded('priceTiers') ? $product->priceTiers : collect();
                        $unitPriceExcl = (float) ($tiers->first()->unit_price ?? $product->base_price ?? 0);
                        $vatRate = (float) ($product->vat_rate ?? 0.1);
                        $dsUrl = $resolveDatasheet($product);
                    @endphp
                    <article class="flex flex-col justify-between rounded-[6px] border border-[#D0D7DE] bg-white p-3.5 hover:border-[#0070C0] transition-colors">
                        <div class="space-y-2.5">
                            <a href="{{ $pUrl }}" class="flex h-[132px] items-center justify-center rounded-[4px] border border-[#D0D7DE]/70 bg-white p-2">
                                <img
                                    src="{{ $img }}"
                                    alt="{{ $product->mpn }}"
                                    width="180"
                                    height="120"
                                    loading="lazy"
                                    class="max-h-[116px] w-auto object-contain"
                                >
                            </a>

                            <div>
                                <div class="text-[12px] text-[#4A5568] truncate">{{ $product->brand->name ?? '—' }}</div>
                                <h3 class="mt-0.5 text-[14px] leading-[19px]">
                                    <a href="{{ $pUrl }}" class="ew-mono font-bold text-[#0070C0] hover:underline break-all">
                                        {{ $product->mpn }}
                                    </a>
                                </h3>
                                <p class="mt-1 text-[12.5px] leading-[18px] text-[#1A202C] line-clamp-2">
                                    {{ $product->short_description ?: $product->name }}
                                </p>
                            </div>
                        </div>

                        <div class="mt-3 space-y-2.5 border-t border-[#D0D7DE] pt-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <x-badge :variant="$stockVar">
                                    {{ $avail > 0 ? number_format($avail) . ' Còn hàng' : 'Hết hàng' }}
                                </x-badge>
                                @if ($product->is_new)
                                    <x-badge variant="new">Mới</x-badge>
                                @endif
                            </div>

                            <div class="flex items-center justify-between gap-2">
                                <x-price :amount-excl="$unitPriceExcl" :vat-rate="$vatRate" show-vat-label class="text-[14px] font-bold text-[#1A202C]" />
                            </div>

                            <div class="flex items-center justify-between gap-2">
                                <x-button :href="$pUrl" variant="primary" size="sm" class="flex-1">
                                    Xem chi tiết
                                </x-button>
                                @if ($dsUrl)
                                    <a
                                        href="{{ $dsUrl }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        aria-label="Datasheet PDF {{ $product->mpn }}"
                                        class="inline-flex min-h-[44px] md:min-h-0 md:h-[30px] items-center gap-1 rounded-[4px] border border-[#D0D7DE] px-2 text-[12px] font-semibold text-[#B91C1C] hover:bg-[#FEE2E2]/40"
                                    >
                                        <x-icon name="pdf" size="14" />
                                        <span>PDF</span>
                                    </a>
                                @else
                                    <span class="text-[11.5px] text-[#4A5568]">Chưa có PDF</span>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- 4. Featured Manufacturers Strip --}}
    <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-[#003366]">Nhà sản xuất trong danh mục</h2>
            <a href="/brands" class="text-[13px] font-semibold text-[#0070C0] hover:underline">
                Danh mục hãng A–Z →
            </a>
        </div>

        @if ($brands->isEmpty())
            <p class="text-[13px] text-[#4A5568]">Chưa có dữ liệu nhà sản xuất.</p>
        @else
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:grid-cols-8">
                @foreach ($brands as $brand)
                    <a
                        href="/brands/{{ rawurlencode((string) $brand->slug) }}"
                        class="flex min-h-[56px] flex-col items-center justify-center rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] px-2.5 py-2 text-center hover:border-[#0070C0] hover:bg-[#EBF3FA] transition-colors"
                    >
                        @if (filled($brand->logo_path))
                            <img src="{{ $brand->logo_path }}" alt="{{ $brand->name }}" width="96" height="28" loading="lazy" class="max-h-[28px] w-auto object-contain">
                        @else
                            <span class="ew-mono text-[11px] font-bold text-[#004A85]">{{ $brand->code }}</span>
                            <span class="mt-0.5 text-[12px] font-semibold text-[#1A202C] line-clamp-1">{{ $brand->name }}</span>
                        @endif
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- 5. Engineering Tools Block --}}
    <section class="grid grid-cols-1 gap-3 md:grid-cols-3">
        <a href="/bom" class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 hover:border-[#0070C0] transition-colors">
            <div class="flex items-center gap-2 text-[#E66E00]">
                <x-icon name="bom" size="20" />
                <h3 class="text-[#003366]">Công cụ BOM</h3>
            </div>
            <p class="mt-1.5 text-[13px] text-[#4A5568]">Tải lên danh sách linh kiện CSV/XLSX để đối khớp mã MPN và tính số lượng theo số mạch.</p>
        </a>

        <a href="/tools" class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 hover:border-[#0070C0] transition-colors">
            <div class="flex items-center gap-2 text-[#004A85]">
                <x-icon name="cpu" size="20" />
                <h3 class="text-[#003366]">Bộ tính toán Kỹ thuật</h3>
            </div>
            <p class="mt-1.5 text-[13px] text-[#4A5568]">Tra vòng màu điện trở, tính điện trở hạn dòng LED, cầu phân áp và quy đổi đơn vị tụ điện.</p>
        </a>

        <a href="/support" class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 hover:border-[#0070C0] transition-colors">
            <div class="flex items-center gap-2 text-[#0F766E]">
                <x-icon name="shield" size="20" />
                <h3 class="text-[#003366]">Hỗ trợ Kỹ thuật &amp; ESD</h3>
            </div>
            <p class="mt-1.5 text-[13px] text-[#4A5568]">Hướng dẫn đặt hàng, quy chuẩn đóng gói chống tĩnh điện ESD và chính sách hóa đơn VAT.</p>
        </a>
    </section>
</div>
@endsection
