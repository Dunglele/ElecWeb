@php
    $bom = $bom ?? null;
    $items = $items ?? ($bom && $bom->relationLoaded('items') ? $bom->items : collect());
    $summary = $summary ?? [];
    $shareUrl = $shareUrl ?? null;
    $boardMultiplier = (int) old('board_multiplier', $bom->board_multiplier ?? 1);
    if ($boardMultiplier < 1) $boardMultiplier = 1;
    $isReadOnly = (bool) ($isReadOnly ?? false);
    $prefillMpn = is_scalar($m = request()->query('mpn', '')) ? trim((string) $m) : '';
    $prefillRawLines = old('raw_lines', $prefillMpn !== '' ? "{$prefillMpn}, 1, U1" : '');
@endphp

@extends('layouts.storefront', [
    'title' => 'Công cụ BOM (Bill of Materials) | ElecWeb HUIT',
    'noindex' => true,
])

@section('content')
<div class="ew-container py-5 space-y-5">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Trang chủ', 'url' => '/'], ['label' => 'Công cụ BOM']]" />
            <h1 class="mt-1 text-[#003366]">
                {{ $bom && filled($bom->name) ? 'Dự án BOM: ' . $bom->name : 'Công cụ Nhập & Đối khớp BOM (Bill of Materials)' }}
            </h1>
            <p class="mt-1 text-[13.5px] text-[#4A5568]">
                Hỗ trợ tệp CSV/XLSX xuất từ Altium, KiCad, EasyEDA hoặc dán nhanh danh sách mã linh kiện để đối khớp tồn kho &amp; giá bậc thang.
            </p>
        </div>

        @if ($shareUrl)
            <div class="flex items-center gap-2 rounded-[4px] border border-[#D0D7DE] bg-white px-3 py-1.5 text-[12.5px]">
                <span class="text-[#4A5568]">Link chia sẻ chỉ đọc:</span>
                <code class="ew-mono text-[#004A85] max-w-[200px] truncate">{{ $shareUrl }}</code>
                <button type="button" data-copy="{{ $shareUrl }}" class="font-semibold text-[#0070C0] hover:underline cursor-pointer">Copy</button>
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div role="alert" class="rounded-[6px] border border-[#B91C1C]/40 bg-[#FEE2E2] p-3 text-[13px] text-[#B91C1C]">
            {{ $errors->first() }}
        </div>
    @endif

    @if (! $isReadOnly)
        {{-- Step 1: Import CSV/XLSX or Paste List + Column Mapping --}}
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-4">
            <h2 class="text-[16px] font-semibold text-[#004A85]">1. Tải tệp BOM hoặc Dán danh sách &amp; Ánh xạ cột</h2>
            <form method="POST" action="/bom/import" enctype="multipart/form-data" data-submit-lock class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="ew-bom-file" class="block text-[13px] font-semibold text-[#1A202C]">Tải tệp CSV / XLSX (Altium, KiCad, EasyEDA)</label>
                        <input id="ew-bom-file" type="file" name="bom_file" accept=".csv,.xlsx,.txt" class="block w-full rounded-[4px] border border-[#D0D7DE] bg-[#F4F6F9] p-2 text-[13px]">
                        <p class="text-[12px] text-[#4A5568]">Giới hạn kích thước &amp; MIME được xác thực phía máy chủ.</p>
                    </div>

                    <div class="space-y-1.5">
                        <label for="ew-bom-paste" class="block text-[13px] font-semibold text-[#1A202C]">Hoặc dán nhanh danh sách (mỗi dòng: MPN, Số lượng, Designator)</label>
                        <textarea
                            id="ew-bom-paste"
                            name="raw_lines"
                            rows="3"
                            placeholder="STM32F103C8T6, 2, U1-U2&#10;RC0805FR-0710KL, 20, R1-R20"
                            class="w-full rounded-[4px] border border-[#D0D7DE] p-2 ew-mono text-[12.5px]"
                        >{{ $prefillRawLines }}</textarea>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                    <x-input name="col_mpn" label="Cột MPN" value="MPN" :mono="true" />
                    <x-input name="col_qty" label="Cột Số lượng" value="Quantity" :mono="true" />
                    <x-input name="col_designator" label="Cột Designator" value="Designator" :mono="true" />
                    <x-button type="submit" variant="primary" size="md" full-width>
                        Đối khớp kho ElecWeb HUIT
                    </x-button>
                </div>
            </form>
        </section>
    @endif

    {{-- Step 2: Matched BOM Table + Multiplier + Push to Cart --}}
    @if ($items->isNotEmpty())
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 sm:p-5 space-y-4">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-[16px] font-semibold text-[#003366]">2. Kết quả đối khớp BOM ({{ $items->count() }} dòng)</h2>
                    @if (! empty($summary))
                        <div class="mt-1 flex flex-wrap gap-2 text-[12px]">
                            <x-badge variant="in-stock">Khớp: {{ $summary['matched'] ?? 0 }}</x-badge>
                            <x-badge variant="warn">Tồn không đủ: {{ $summary['insufficient'] ?? 0 }}</x-badge>
                            <x-badge variant="out-of-stock">Chưa khớp / Hết: {{ $summary['unmatched'] ?? 0 }}</x-badge>
                        </div>
                    @endif
                </div>

                @if (! $isReadOnly)
                    <form method="POST" action="/bom/recalculate" class="flex items-center gap-2">
                        @csrf
                        @if ($bom)
                            <input type="hidden" name="bom_id" value="{{ $bom->id }}">
                        @endif
                        <label for="ew-board-mult" class="text-[13px] font-semibold text-[#1A202C]">Số lượng mạch (× N board):</label>
                        <input id="ew-board-mult" type="number" name="board_multiplier" min="1" value="{{ $boardMultiplier }}" class="h-[36px] w-20 rounded-[4px] border border-[#D0D7DE] px-2 text-right ew-mono font-semibold">
                        <x-button type="submit" variant="outline" size="md">Tính lại</x-button>
                    </form>
                @endif
            </div>

            <x-table caption="Kết quả đối khớp BOM ElecWeb HUIT">
                <x-slot:head>
                    <tr>
                        <th>#</th>
                        <th>MPN nhập vào</th>
                        <th>Designator</th>
                        <th class="text-right">SL / mạch</th>
                        <th class="text-right">Tổng SL (×{{ $boardMultiplier }})</th>
                        <th>Trạng thái đối khớp</th>
                        <th>Linh kiện khớp / Gợi ý thay thế</th>
                        <th class="text-right">Ước tính dòng</th>
                    </tr>
                </x-slot:head>
                @foreach ($items as $idx => $bi)
                    @php
                        $ms = (string) ($bi->match_status ?? 'unmatched');
                        $mv = match ($ms) {
                            'matched' => 'in-stock',
                            'insufficient_stock' => 'warn',
                            default => 'out-of-stock',
                        };
                        $ml = match ($ms) {
                            'matched' => 'Khớp kho',
                            'insufficient_stock' => 'Tồn không đủ',
                            'out_of_stock' => 'Hết hàng',
                            default => 'Chưa khớp',
                        };
                        $qtyBoard = max(1, (int) ($bi->quantity_per_board ?? 1));
                        $totalQty = $qtyBoard * $boardMultiplier;
                        $matched = $bi->relationLoaded('matchedProduct') ? $bi->matchedProduct : null;
                        $suggested = $bi->relationLoaded('suggestedProduct') ? $bi->suggestedProduct : null;
                        $unitExcl = (float) ($bi->unit_price_cached ?? ($matched->base_price ?? 0));
                    @endphp
                    <tr>
                        <td class="ew-mono text-[#4A5568]">{{ $bi->line_number ?? ($idx + 1) }}</td>
                        <td class="ew-mono font-semibold text-[#1A202C]">{{ $bi->raw_mpn }}</td>
                        <td class="ew-mono text-[12px] text-[#4A5568]">{{ $bi->designator ?: '—' }}</td>
                        <td class="text-right ew-mono">{{ number_format($qtyBoard) }}</td>
                        <td class="text-right ew-mono font-bold text-[#004A85]">{{ number_format($totalQty) }}</td>
                        <td><x-badge :variant="$mv">{{ $ml }}</x-badge></td>
                        <td>
                            @if ($matched)
                                <div class="ew-mono font-semibold text-[#0070C0]">{{ $matched->mpn }}</div>
                                <div class="text-[11.5px] text-[#4A5568]">{{ $matched->elecweb_sku }}</div>
                            @elseif ($suggested)
                                <div class="text-[11.5px] text-[#B45309]">Gợi ý thay thế: <span class="ew-mono font-semibold">{{ $suggested->mpn }}</span></div>
                            @else
                                <span class="text-[12px] text-[#4A5568]">Không tìm thấy mã tương ứng</span>
                            @endif
                        </td>
                        <td class="text-right ew-mono font-semibold">
                            @if ($unitExcl > 0)
                                <x-price :amount-excl="$unitExcl * $totalQty" />
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-table>

            @if (! $isReadOnly)
                <div class="flex flex-col gap-3 border-t border-[#D0D7DE] pt-4 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
                    <form method="POST" action="/bom/save" data-submit-lock class="flex flex-wrap items-center gap-2">
                        @csrf
                        @if ($bom)
                            <input type="hidden" name="bom_id" value="{{ $bom->id }}">
                        @endif
                        <input type="hidden" name="board_multiplier" value="{{ $boardMultiplier }}">
                        <input type="text" name="name" value="{{ old('name', $bom->name ?? '') }}" required placeholder="Tên dự án BOM..." aria-label="Tên dự án BOM" class="h-[36px] w-56 rounded-[4px] border border-[#D0D7DE] px-2.5 text-[13px]">
                        <x-button type="submit" variant="outline" size="md">Lưu dự án BOM</x-button>
                    </form>

                    <div class="flex flex-wrap items-center gap-2">
                        @if ($bom)
                            <x-button href="/bom/{{ $bom->id }}/export?format=csv" variant="outline" size="md">Xuất CSV</x-button>
                            <x-button href="/bom/{{ $bom->id }}/export?format=pdf" variant="outline" size="md">Xuất Báo giá PDF</x-button>
                        @endif
                        <form method="POST" action="/bom/add-to-cart" data-submit-lock>
                            @csrf
                            @if ($bom)
                                <input type="hidden" name="bom_id" value="{{ $bom->id }}">
                            @endif
                            <input type="hidden" name="board_multiplier" value="{{ $boardMultiplier }}">
                            <x-button type="submit" variant="cta" size="lg">
                                <x-icon name="cart" size="16" />
                                Đẩy dòng hợp lệ vào Giỏ hàng
                            </x-button>
                        </form>
                    </div>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection
