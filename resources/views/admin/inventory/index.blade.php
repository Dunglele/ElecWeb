@php
    $inventory = $inventory ?? collect();
    $q = (string) request()->query('q', '');
    $lowOnly = (bool) request()->query('low_stock');
@endphp

@extends('layouts.admin', [
    'title' => 'Quản lý Kho hàng | ElecWeb HUIT Admin',
    'activeModule' => 'inventory',
])

@section('content')
<div class="space-y-4">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'Quản lý Kho hàng']]" />
        <h1 class="mt-1 text-[#003366]">Tồn kho thời gian thực (`available = on_hand - reserved`)</h1>
    </div>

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
                    <th class="text-right">Tồn vật lý (on_hand)</th>
                    <th class="text-right">Đang giữ chỗ (reserved)</th>
                    <th class="text-right">Khả dụng (available)</th>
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
</div>
@endsection
