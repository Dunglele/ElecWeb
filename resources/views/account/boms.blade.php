@php
    $boms = $boms ?? collect();
@endphp

@extends('layouts.account', [
    'title' => 'Danh sách BOM & Dự án | ElecWeb HUIT',
    'activeMenu' => 'boms',
])

@section('account_content')
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-[#003366]">Danh sách BOM &amp; Dự án đã lưu</h1>
        <x-button href="/bom" variant="primary" size="md">+ Tạo / Nhập BOM mới</x-button>
    </div>

    @if (is_countable($boms) && count($boms) === 0)
        <x-empty-state icon="bom" title="Chưa có danh sách BOM nào">
            <x-button href="/bom" variant="primary" size="sm">Mở Công cụ BOM</x-button>
        </x-empty-state>
    @else
        <x-table caption="Danh sách dự án BOM đã lưu">
            <x-slot:head>
                <tr>
                    <th>Tên dự án BOM</th>
                    <th class="text-right">Số dòng</th>
                    <th class="text-right">Hệ số mạch</th>
                    <th class="text-right">Ước tính hiện hành</th>
                    <th class="text-right">Thao tác</th>
                </tr>
            </x-slot:head>
            @foreach ($boms as $bom)
                <tr>
                    <td>
                        <div class="font-semibold text-[#004A85]">{{ $bom->name }}</div>
                        @if ($bom->is_public_readonly && filled($bom->share_token))
                            <div class="text-[11.5px] text-[#0F766E]">Đang chia sẻ chỉ đọc</div>
                        @endif
                    </td>
                    <td class="text-right ew-mono">{{ number_format((int) ($bom->items_count ?? 0)) }}</td>
                    <td class="text-right ew-mono">×{{ (int) ($bom->board_multiplier ?? 1) }}</td>
                    <td class="text-right ew-mono font-semibold">{{ number_format(round((float) ($bom->estimated_total ?? 0)), 0, ',', '.') }} ₫</td>
                    <td class="text-right whitespace-nowrap">
                        <div class="inline-flex flex-wrap justify-end gap-1.5">
                            <x-button href="/bom?bom_id={{ $bom->id }}" variant="outline" size="sm">Mở</x-button>
                            <form method="POST" action="/account/boms/{{ $bom->id }}/duplicate" class="inline">@csrf<x-button type="submit" variant="outline" size="sm">Nhân bản</x-button></form>
                            <form method="POST" action="/bom/add-to-cart" class="inline">@csrf<input type="hidden" name="bom_id" value="{{ $bom->id }}"><x-button type="submit" variant="cta" size="sm">Đẩy giỏ</x-button></form>
                            <form method="POST" action="/account/boms/{{ $bom->id }}" class="inline">@csrf @method('DELETE')<x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C]">Xóa</x-button></form>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif
</div>
@endsection
