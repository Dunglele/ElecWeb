@php
    $inventory = $inventory ?? collect();
    $suppliers = $suppliers ?? collect();
    $products = $products ?? collect();
    $recentReceipts = $recentReceipts ?? collect();
    $ledgerEntries = $ledgerEntries ?? collect();
    $q = is_scalar($v = request()->query('q', '')) ? trim((string) $v) : '';
    $lowOnly = is_scalar($v = request()->query('low_stock')) && in_array(strtolower((string) $v), ['1', 'true', 'on'], true);
    $productOptions = $products->mapWithKeys(fn ($p) => [$p->id => "{$p->mpn} ({$p->elecweb_sku})"])->all();
    $adminUser = auth()->user();
    $can = static fn (string $perm): bool => $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($perm);
@endphp

@extends('layouts.admin', [
    'title' => 'Quản lý Kho hàng | ElecWeb HUIT Admin',
    'activeModule' => 'inventory',
])

@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Quản lý Kho hàng']]" />
            <h1 class="mt-1 text-[#003366]">Quản lý Kho hàng &amp; Sổ biến động (Stock Ledger)</h1>
        </div>
        <x-button href="/admin/inventory/ledger" variant="outline" size="md">Xem Sổ Stock Ledger</x-button>
    </div>

    @if (session('status'))
        <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
    @endif

    {{-- Goods Receipt & Stock Adjustment Forms (RBAC guarded) --}}
    @if ($can('inventory.create') || $can('inventory.update'))
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            @if ($can('inventory.create'))
                <form method="POST" action="/admin/inventory/receipts" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                    @csrf
                    <h2 class="text-[15px] font-semibold text-[#004A85]">+ Tạo phiếu Nhập kho (Goods Receipt)</h2>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <x-select name="supplier_id" label="Nhà cung cấp" placeholder="— Chọn nhà cung cấp —" :options="$suppliers->pluck('name', 'id')->all()" />
                        <x-input name="reference_no" label="Số chứng từ / PO nhập" placeholder="VD: GRN-2026-01" :mono="true" />
                        <x-select name="items[0][product_id]" label="Linh kiện (MPN / SKU)" placeholder="Chọn sản phẩm..." :options="$productOptions" :required="true" />
                        <x-input name="items[0][quantity]" type="number" min="1" value="10" label="Số lượng nhập" :mono="true" :required="true" />
                        <x-input name="items[0][unit_cost]" type="number" step="0.01" min="0" value="0" label="Giá vốn đơn vị (VND)" :mono="true" :required="true" />
                        <x-input name="items[0][bin_location]" label="Vị trí kệ (Bin)" placeholder="VD: A2-R04" :mono="true" />
                    </div>
                    <x-button type="submit" variant="cta" size="md">Ghi nhận Nhập kho</x-button>
                </form>
            @endif

            @if ($can('inventory.update'))
                <form method="POST" action="/admin/inventory/adjust" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                    @csrf
                    <h2 class="text-[15px] font-semibold text-[#004A85]">Điều chỉnh tồn kho / Ngưỡng cảnh báo</h2>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                        <x-select name="product_id" label="Linh kiện (MPN / SKU)" placeholder="Chọn sản phẩm..." :options="$productOptions" :required="true" />
                        <x-input name="delta_on_hand" type="number" value="0" label="Chênh lệch tồn (+ / -)" :mono="true" :required="true" />
                        <x-input name="bin_location" label="Cập nhật vị trí kệ (Bin)" placeholder="VD: B1-R02" :mono="true" />
                        <x-input name="low_stock_threshold" type="number" min="0" label="Ngưỡng cảnh báo tồn thấp" :mono="true" />
                    </div>
                    <x-input name="reason" label="Lý do điều chỉnh (ghi Stock Ledger)" placeholder="Kiểm kê định kỳ / hư hỏng ESD..." :required="true" />
                    <x-button type="submit" variant="primary" size="md">Xác nhận Điều chỉnh</x-button>
                </form>
            @endif
        </div>
    @endif

    <form method="GET" action="/admin/inventory" class="flex flex-wrap items-end gap-2.5 rounded-[6px] border border-[#D0D7DE] bg-white p-3.5">
        <div class="min-w-[220px] flex-1">
            <x-input name="q" label="Tìm MPN / ElecWeb SKU / Vị trí kệ (Bin)" :value="$q" :mono="true" />
        </div>
        <x-checkbox name="low_stock" value="1" label="Chỉ hiện dưới ngưỡng cảnh báo" :checked="$lowOnly" />
        <x-button type="submit" variant="primary" size="md">Lọc kho</x-button>
        <x-button href="/admin/inventory" variant="outline" size="md">Đặt lại</x-button>
    </form>

    @if (is_countable($inventory) && count($inventory) === 0)
        <x-empty-state icon="warehouse" title="Không có bản ghi tồn kho phù hợp" />
    @else
        <x-table caption="Bảng tồn kho thời gian thực ElecWeb HUIT">
            <x-slot:head>
                <tr>
                    <th>MPN / ElecWeb SKU</th>
                    <th>Vị trí kệ (Bin)</th>
                    <th class="text-right">Tồn vật lý</th>
                    <th class="text-right">Đang giữ chỗ</th>
                    <th class="text-right">Khả dụng</th>
                    <th class="text-right">Ngưỡng cảnh báo</th>
                    <th>Trạng thái</th>
                </tr>
            </x-slot:head>
            @foreach ($inventory as $row)
                @php
                    $prod = $row->product ?? null;
                    $onHand = (int) $row->on_hand;
                    $reserved = (int) $row->reserved;
                    $avail = max(0, $onHand - $reserved);
                    $threshold = (int) $row->low_stock_threshold;
                    $variant = $avail <= 0 ? 'out-of-stock' : ($avail <= $threshold ? 'warn' : 'in-stock');
                    $statusLabel = $avail <= 0 ? 'Hết hàng' : ($avail <= $threshold ? 'Tồn thấp' : 'Ổn định');
                @endphp
                <tr>
                    <td>
                        <div class="ew-mono font-bold text-[#004A85]">{{ $prod->mpn ?? 'Product #' . $row->product_id }}</div>
                        <div class="ew-mono text-[11.5px] text-[#4A5568]">{{ $prod->elecweb_sku ?? '' }}</div>
                    </td>
                    <td class="ew-mono font-semibold">{{ $row->bin_location ?: '—' }}</td>
                    <td class="text-right ew-mono">{{ number_format($onHand) }}</td>
                    <td class="text-right ew-mono text-[#B45309]">{{ number_format($reserved) }}</td>
                    <td class="text-right ew-mono font-bold text-[#1A202C]">{{ number_format($avail) }}</td>
                    <td class="text-right ew-mono text-[#4A5568]">{{ number_format($threshold) }}</td>
                    <td><x-badge :variant="$variant">{{ $statusLabel }}</x-badge></td>
                </tr>
            @endforeach
        </x-table>

        @if (is_object($inventory) && method_exists($inventory, 'currentPage'))
            <x-pagination :paginator="$inventory" base-url="/admin/inventory" class="rounded-[4px] border border-[#D0D7DE]" />
        @endif
    @endif

    {{-- Recent Stock Ledger Entries --}}
    @if (is_countable($ledgerEntries) && count($ledgerEntries) > 0)
        <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
            <h2 class="text-[15px] font-semibold text-[#003366]">Biến động tồn kho gần nhất (Stock Ledger)</h2>
            <x-table caption="Sổ biến động tồn kho">
                <x-slot:head>
                    <tr>
                        <th>Thời gian</th>
                        <th>MPN</th>
                        <th>Loại biến động</th>
                        <th class="text-right">Δ Tồn vật lý</th>
                        <th class="text-right">Δ Giữ chỗ</th>
                        <th>Ghi chú</th>
                    </tr>
                </x-slot:head>
                @foreach ($ledgerEntries as $entry)
                    @php $mt = is_object($entry->movement_type) ? $entry->movement_type->value : (string) $entry->movement_type; @endphp
                    <tr>
                        <td class="ew-mono text-[12px] whitespace-nowrap">{{ optional($entry->created_at)->format('d/m/Y H:i') }}</td>
                        <td class="ew-mono font-semibold text-[#004A85]">{{ $entry->product->mpn ?? ('#' . $entry->product_id) }}</td>
                        <td><x-badge variant="neutral">{{ $mt }}</x-badge></td>
                        <td class="text-right ew-mono font-semibold">{{ $entry->delta_on_hand > 0 ? '+' . $entry->delta_on_hand : $entry->delta_on_hand }}</td>
                        <td class="text-right ew-mono">{{ $entry->delta_reserved > 0 ? '+' . $entry->delta_reserved : $entry->delta_reserved }}</td>
                        <td class="text-[12.5px] text-[#4A5568]">{{ $entry->reason ?? $entry->notes ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-table>
        </section>
    @endif
</div>
@endsection
