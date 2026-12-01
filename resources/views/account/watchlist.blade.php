@php
    $watchlist = $watchlist ?? collect();
@endphp

@extends('layouts.account', [
    'title' => 'Sản phẩm quan tâm & Cảnh báo kho | ElecWeb HUIT',
    'activeMenu' => 'watchlist',
])

@section('account_content')
<div class="space-y-4">
    <h1 class="text-[#003366]">Sản phẩm quan tâm &amp; Cảnh báo có hàng (Watchlist)</h1>

    @if (is_countable($watchlist) && count($watchlist) === 0)
        <x-empty-state icon="heart" title="Danh sách quan tâm đang trống" description="Thêm linh kiện để theo dõi biến động tồn kho và nhận email khi hàng về.">
            <x-button href="/search" variant="primary" size="sm">Tra cứu linh kiện</x-button>
        </x-empty-state>
    @else
        <x-table caption="Danh sách linh kiện đang theo dõi">
            <x-slot:head>
                <tr>
                    <th>MPN / SKU</th>
                    <th>Tồn kho hiện tại</th>
                    <th>Cảnh báo email</th>
                    <th class="text-right">Thao tác</th>
                </tr>
            </x-slot:head>
            @foreach ($watchlist as $w)
                @php
                    $prod = $w->product ?? null;
                    $avail = (int) ($prod->inventoryBalance->available ?? 0);
                @endphp
                <tr>
                    <td>
                        <div class="ew-mono font-bold text-[#0070C0]">{{ $prod->mpn ?? '—' }}</div>
                        <div class="text-[12px] text-[#4A5568]">{{ $prod->name ?? '' }}</div>
                    </td>
                    <td>
                        <x-badge :variant="$avail > 0 ? 'in-stock' : 'out-of-stock'">
                            {{ $avail > 0 ? number_format($avail) . ' Còn hàng' : 'Hết hàng' }}
                        </x-badge>
                    </td>
                    <td class="text-[12.5px]">{{ $w->notify_on_restock ? 'Đang bật' : 'Tắt' }}</td>
                    <td class="text-right whitespace-nowrap">
                        <div class="inline-flex gap-1.5">
                            @if ($prod && $avail > 0)
                                <form method="POST" action="/cart/items" class="inline">@csrf<input type="hidden" name="product_id" value="{{ $prod->id }}"><input type="hidden" name="quantity" value="{{ $prod->moq ?? 1 }}"><x-button type="submit" variant="cta" size="sm">Mua</x-button></form>
                            @endif
                            <form method="POST" action="/account/watchlist/{{ $w->id }}" class="inline">@csrf @method('DELETE')<x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C]">Bỏ theo dõi</x-button></form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
