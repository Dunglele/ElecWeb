@extends('layouts.storefront', [
    'title' => 'Bộ Công cụ Tính toán Kỹ thuật | ElecWeb HUIT',
    'canonical' => url('/tools'),
])

@section('content')
<div class="ew-container py-5 space-y-6">
    <div>
        <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => __('ui.nav.tools')]]" />
        <h1 class="mt-1 text-[#003366]">Bộ Công cụ Tính toán Điện tử (Client-Side)</h1>
        <p class="mt-1 text-[14px] text-[#4A5568]">
            Tính toán tức thì không cần tải lại trang và tra cứu nhanh linh kiện có giá trị tương ứng trên ElecWeb HUIT.
        </p>
    </div>

    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
        {{-- 1. Resistor Color Code (4/5 bands) --}}
        <section data-calc-resistor class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <div class="flex items-center justify-between gap-2 border-b border-[#D0D7DE] pb-2.5">
                <h2 class="text-[16px] font-semibold text-[#004A85]">1. Tra vòng màu Điện trở (4 / 5 vạch)</h2>
                <select data-res-bands aria-label="Số vạch màu" class="h-[32px] rounded-[4px] border border-[#D0D7DE] px-2 text-[12.5px]">
                    <option value="4">4 vạch</option>
                    <option value="5">5 vạch</option>
                </select>
            </div>

            @php
                $digitColors = [
                    'black' => 'Đen (0)', 'brown' => 'Nâu (1)', 'red' => 'Đỏ (2)', 'orange' => 'Cam (3)',
                    'yellow' => 'Vàng (4)', 'green' => 'Lục (5)', 'blue' => 'Lam (6)', 'violet' => 'Tím (7)',
                    'grey' => 'Xám (8)', 'white' => 'Trắng (9)',
                ];
                $multColors = [
                    'black' => 'Đen (×1Ω)', 'brown' => 'Nâu (×10Ω)', 'red' => 'Đỏ (×100Ω)', 'orange' => 'Cam (×1kΩ)',
                    'yellow' => 'Vàng (×10kΩ)', 'green' => 'Lục (×100kΩ)', 'blue' => 'Lam (×1MΩ)', 'gold' => 'Vàng kim (×0.1)', 'silver' => 'Bạc (×0.01)',
                ];
                $tolColors = ['brown' => 'Nâu (±1%)', 'red' => 'Đỏ (±2%)', 'green' => 'Lục (±0.5%)', 'gold' => 'Vàng kim (±5%)', 'silver' => 'Bạc (±10%)'];
            @endphp

            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <x-select name="res_b1" label="Vạch 1" :options="$digitColors" selected="brown" data-res-b1 />
                <x-select name="res_b2" label="Vạch 2" :options="$digitColors" selected="black" data-res-b2 />
                <div data-res-b3-wrap class="hidden">
                    <x-select name="res_b3" label="Vạch 3" :options="$digitColors" selected="black" data-res-b3 />
                </div>
                <x-select name="res_mult" label="Hệ số nhân" :options="$multColors" selected="orange" data-res-mult />
                <x-select name="res_tol" label="Sai số" :options="$tolColors" selected="brown" data-res-tol />
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[4px] bg-[#F4F6F9] p-3">
                <div>
                    <div class="text-[11.5px] text-[#4A5568]">Giá trị điện trở</div>
                    <div data-res-output class="ew-mono text-[18px] font-bold text-[#004A85]">10 kΩ ±1%</div>
                </div>
                <x-button href="/search?q=10k" variant="primary" size="sm" data-res-search-link>
                    Tìm linh kiện giá trị này →
                </x-button>
            </div>
        </section>

        {{-- 2. LED Current-Limiting Resistor --}}
        <section data-calc-led class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#004A85] border-b border-[#D0D7DE] pb-2.5">2. Tính Điện trở hạn dòng LED</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <x-input name="led_vs" type="number" step="0.1" label="Nguồn Vs (V)" value="5" :mono="true" data-led-vs />
                <x-input name="led_vf" type="number" step="0.1" label="Áp thuận Vf (V)" value="2.0" :mono="true" data-led-vf />
                <x-input name="led_if" type="number" step="1" label="Dòng If (mA)" value="15" :mono="true" data-led-if />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[4px] bg-[#F4F6F9] p-3">
                <div>
                    <div class="text-[11.5px] text-[#4A5568]">Điện trở khuyến nghị &amp; Công suất tiêu tán</div>
                    <div data-led-r class="ew-mono text-[18px] font-bold text-[#004A85]">200 Ω</div>
                    <div data-led-p class="ew-mono text-[12px] text-[#4A5568]">45.0 mW</div>
                </div>
                <x-button href="/search?q=200R" variant="primary" size="sm" data-led-search-link>
                    Tìm điện trở này →
                </x-button>
            </div>
        </section>

        {{-- 3. Voltage Divider --}}
        <section data-calc-divider class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#004A85] border-b border-[#D0D7DE] pb-2.5">3. Tính Cầu phân áp (Voltage Divider)</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <x-input name="div_vin" type="number" step="0.1" label="Vin (V)" value="12" :mono="true" data-div-vin />
                <x-input name="div_r1" type="number" step="1" label="R1 (Ω)" value="10000" :mono="true" data-div-r1 />
                <x-input name="div_r2" type="number" step="1" label="R2 (Ω)" value="3300" :mono="true" data-div-r2 />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-[4px] bg-[#F4F6F9] p-3">
                <div>
                    <div class="text-[11.5px] text-[#4A5568]">Điện áp đầu ra Vout = Vin × R2 / (R1 + R2)</div>
                    <div data-div-vout class="ew-mono text-[18px] font-bold text-[#004A85]">2.977 V</div>
                </div>
                <x-button href="/search?q=3.3k" variant="primary" size="sm" data-div-search-link>
                    Tìm điện trở R2 →
                </x-button>
            </div>
        </section>

        {{-- 4. Capacitor Unit Converter --}}
        <section data-calc-cap class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#004A85] border-b border-[#D0D7DE] pb-2.5">4. Quy đổi đơn vị Tụ điện (pF / nF / µF)</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input name="cap_val" type="number" step="any" label="Giá trị điện dung" value="100" :mono="true" data-cap-val />
                <x-select name="cap_unit" label="Đơn vị đầu vào" :options="['pF' => 'Picofarad (pF)', 'nF' => 'Nanofarad (nF)', 'uF' => 'Microfarad (µF)']" selected="nF" data-cap-unit />
            </div>
            <div class="rounded-[4px] bg-[#F4F6F9] p-3 space-y-2">
                <dl class="grid grid-cols-3 gap-2 ew-mono text-[13px]">
                    <div><dt class="text-[11px] text-[#4A5568]">pF</dt><dd data-cap-pf class="font-bold text-[#1A202C]">100000 pF</dd></div>
                    <div><dt class="text-[11px] text-[#4A5568]">nF</dt><dd data-cap-nf class="font-bold text-[#004A85]">100 nF</dd></div>
                    <div><dt class="text-[11px] text-[#4A5568]">µF</dt><dd data-cap-uf class="font-bold text-[#1A202C]">0.1 µF</dd></div>
                </dl>
                <div class="pt-1">
                    <x-button href="/search?q=100nF" variant="primary" size="sm" data-cap-search-link>
                        Tìm tụ điện có giá trị này →
                    </x-button>
                </div>
            </div>
        </section>
    </div>
</div>
@endsection
