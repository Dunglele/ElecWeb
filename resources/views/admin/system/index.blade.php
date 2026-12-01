@php
    $activeTab = $activeTab ?? 'roles'; // roles | settings | audit_logs
    $roles = $roles ?? collect();
    $permissions = $permissions ?? collect();
    $settings = $settings ?? [];
    $auditLogs = $auditLogs ?? collect();
    $adminUser = auth()->user();
    $can = static fn (string $perm): bool => $adminUser !== null && method_exists($adminUser, 'hasPermission') && $adminUser->hasPermission($perm);
@endphp

@extends('layouts.admin', [
    'title' => 'Phân quyền RBAC, Cấu hình & Audit Logs | Admin',
    'activeModule' => 'rbac',
])

@section('content')
<div class="space-y-5">
    <div>
        <x-breadcrumb :items="[['label' => 'Admin', 'url' => '/admin'], ['label' => 'RBAC, Cấu hình & Audit Logs']]" />
        <h1 class="mt-1 text-[#003366]">Phân quyền (RBAC), Cấu hình Hệ thống &amp; Nhật ký Audit</h1>
    </div>

    <div class="flex flex-wrap gap-2 border-b border-[#D0D7DE] pb-2">
        <a href="/admin/roles" class="inline-flex min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'roles' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Phân quyền RBAC</a>
        <a href="/admin/settings" class="inline-flex min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'settings' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Cấu hình hệ thống</a>
        <a href="/admin/audit-logs" class="inline-flex min-h-[36px] items-center rounded-[4px] px-3 text-[13px] font-semibold {{ $activeTab === 'audit_logs' ? 'bg-[#004A85] text-white' : 'bg-white border border-[#D0D7DE]' }}">Audit Logs (Bất biến)</a>
    </div>

    @if ($activeTab === 'settings')
        @if ($can('settings.update'))
            <form method="POST" action="/admin/settings" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-4 max-w-2xl">
                @csrf
                @method('PUT')
                <x-input name="store_name" label="Tên cửa hàng" :value="$settings['store_name'] ?? 'ElecWeb HUIT'" :required="true" />
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <x-input name="default_vat_rate" type="number" step="0.01" label="Tỷ lệ VAT mặc định (VD: 0.10)" :value="$settings['default_vat_rate'] ?? '0.10'" :mono="true" />
                    <x-input name="esd_packaging_fee" type="number" step="1000" label="Phụ phí đóng gói ESD (VND)" :value="$settings['esd_packaging_fee'] ?? '15000'" :mono="true" />
                    <x-input name="cod_max_order_amount" type="number" step="1000" label="Ngưỡng tối đa COD (VND)" :value="$settings['cod_max_order_amount'] ?? '5000000'" :mono="true" />
                    <x-input name="hotline_technical" label="Hotline kỹ thuật HUIT" :value="$settings['hotline_technical'] ?? '028-3816-1673'" :mono="true" />
                </div>
                <x-button type="submit" variant="primary" size="md">Lưu cấu hình</x-button>
            </form>
        @else
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-5 space-y-3 max-w-2xl text-[13px]">
                <p class="text-[#4A5568]">Chế độ chỉ đọc (cần quyền <span class="ew-mono font-semibold">settings.update</span> để thay đổi cấu hình).</p>
                <dl class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                    <div><dt class="text-[#4A5568]">Tên cửa hàng</dt><dd class="font-semibold">{{ $settings['store_name'] ?? 'ElecWeb HUIT' }}</dd></div>
                    <div><dt class="text-[#4A5568]">VAT mặc định</dt><dd class="ew-mono font-semibold">{{ $settings['default_vat_rate'] ?? '0.10' }}</dd></div>
                    <div><dt class="text-[#4A5568]">Phụ phí ESD</dt><dd class="ew-mono font-semibold">{{ $settings['esd_packaging_fee'] ?? '15000' }}</dd></div>
                    <div><dt class="text-[#4A5568]">Ngưỡng tối đa COD</dt><dd class="ew-mono font-semibold">{{ $settings['cod_max_order_amount'] ?? '5000000' }}</dd></div>
                    <div><dt class="text-[#4A5568]">Hotline kỹ thuật</dt><dd class="ew-mono font-semibold">{{ $settings['hotline_technical'] ?? '028-3816-1673' }}</dd></div>
                </dl>
            </section>
        @endif
    @elseif ($activeTab === 'audit_logs')
        <x-table caption="Nhật ký thao tác quản trị bất biến">
            <x-slot:head>
                <tr><th>Thời gian</th><th>Người thực hiện</th><th>Hành động</th><th>Đối tượng</th><th>IP</th></tr>
            </x-slot:head>
            @forelse ($auditLogs as $log)
                <tr>
                    <td class="ew-mono text-[12px] whitespace-nowrap">{{ optional($log->created_at)->format('d/m/Y H:i:s') }}</td>
                    <td>{{ $log->actor->name ?? ('User #' . ($log->actor_id ?? 'system')) }}</td>
                    <td class="ew-mono font-semibold text-[#004A85]">{{ $log->action }}</td>
                    <td class="ew-mono text-[12px]">{{ $log->entity_type }} #{{ $log->entity_id }}</td>
                    <td class="ew-mono text-[12px] text-[#4A5568]">{{ $log->ip_address ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-[#4A5568] py-4">Chưa có bản ghi Audit Log.</td></tr>
            @endforelse
        </x-table>
        @if (is_object($auditLogs) && method_exists($auditLogs, 'currentPage'))
            <x-pagination :paginator="$auditLogs" base-url="/admin/audit-logs" class="rounded-[4px] border border-[#D0D7DE]" />
        @endif
    @else
        @if (session('status'))
            <div role="status" class="rounded-[4px] border border-[#157347]/40 bg-[#E8F5E9] px-3 py-2 text-[13px] text-[#157347]">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div role="alert" class="rounded-[4px] border border-[#B91C1C]/40 bg-[#FEE2E2] px-3 py-2 text-[13px] text-[#B91C1C]">{{ $errors->first() }}</div>
        @endif

        @if ($can('roles.create'))
            <form method="POST" action="/admin/roles" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                @csrf
                <h2 class="text-[15px] font-semibold text-[#004A85]">+ Tạo Vai trò RBAC mới</h2>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-4 items-end">
                    <x-input name="name" label="Mã vai trò (snake_case)" placeholder="warehouse_staff" :mono="true" :required="true" />
                    <x-input name="display_name" label="Tên hiển thị" placeholder="Nhân viên Kho" :required="true" />
                    <x-input name="description" label="Mô tả" />
                    <x-button type="submit" variant="primary" size="md" full-width>Tạo vai trò</x-button>
                </div>
            </form>
        @endif

        <x-table caption="Ma trận vai trò phân quyền RBAC">
            <x-slot:head><tr><th>Vai trò (Role)</th><th>Mã</th><th>Mô tả</th><th class="text-right">Số quyền</th>@if ($can('roles.delete'))<th class="text-right">Xóa</th>@endif</tr></x-slot:head>
            @forelse ($roles as $role)
                <tr>
                    <td class="font-semibold text-[#004A85]">{{ $role->display_name ?? $role->name }}</td>
                    <td class="ew-mono text-[12px]">{{ $role->code ?? $role->name ?? '' }}</td>
                    <td class="text-[#4A5568]">{{ $role->description ?: '—' }}</td>
                    <td class="text-right ew-mono">{{ number_format((int) ($role->permissions_count ?? 0)) }}</td>
                    @if ($can('roles.delete'))
                        <td class="text-right">
                            @if (($role->name ?? '') !== 'super_admin' && ! ($role->is_system ?? false))
                                <form method="POST" action="/admin/roles/{{ $role->id }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <x-button type="submit" variant="ghost" size="sm" class="text-[#B91C1C]">Xóa</x-button>
                                </form>
                            @else
                                <span class="text-[11.5px] text-[#4A5568]">Hệ thống</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $can('roles.delete') ? 5 : 4 }}" class="text-center text-[#4A5568] py-4">Chưa có dữ liệu vai trò RBAC.</td></tr>
            @endforelse
        </x-table>

        @if ($can('roles.update') && $roles->isNotEmpty() && $permissions->isNotEmpty())
            <div class="space-y-4">
                @foreach ($roles as $role)
                    @if (($role->name ?? '') !== 'super_admin')
                        @php $assignedIds = $role->relationLoaded('permissions') ? $role->permissions->pluck('id')->all() : $role->permissions()->pluck('permissions.id')->all(); @endphp
                        <form method="POST" action="/admin/roles/{{ $role->id }}/permissions" data-submit-lock class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                            @csrf
                            @method('PUT')
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#D0D7DE] pb-2">
                                <h2 class="text-[15px] font-semibold text-[#004A85]">Cập nhật quyền: {{ $role->display_name ?? $role->name }}</h2>
                                <x-button type="submit" variant="primary" size="sm">Lưu quyền vai trò</x-button>
                            </div>
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 text-[12.5px]">
                                @foreach ($permissions as $perm)
                                    <label class="inline-flex min-h-[36px] items-center gap-1.5 cursor-pointer">
                                        <input type="checkbox" name="permission_ids[]" value="{{ $perm->id }}" @checked(in_array($perm->id, $assignedIds, true)) class="h-4 w-4 accent-[#004A85]">
                                        <span class="ew-mono">{{ $perm->name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </form>
                    @endif
                @endforeach
            </div>
        @endif

        @if ($can('roles.update') && isset($staffUsers) && is_countable($staffUsers) && count($staffUsers) > 0)
            <section class="rounded-[6px] border border-[#D0D7DE] bg-white p-4 space-y-3">
                <h2 class="text-[15px] font-semibold text-[#004A85]">Gán vai trò cho Nhân sự Quản trị</h2>
                <x-table caption="Danh sách nhân sự quản trị">
                    <x-slot:head><tr><th>Nhân sự</th><th>Email</th><th>Gán vai trò</th></tr></x-slot:head>
                    @foreach ($staffUsers as $staff)
                        @php $staffRoleIds = $staff->relationLoaded('roles') ? $staff->roles->pluck('id')->all() : []; @endphp
                        <tr>
                            <td class="font-semibold">{{ $staff->name }}</td>
                            <td class="text-[12.5px] text-[#4A5568]">{{ $staff->email }}</td>
                            <td>
                                <form method="POST" action="/admin/staff/{{ $staff->id }}/roles" data-submit-lock class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    @method('PUT')
                                    @foreach ($roles as $r)
                                        <label class="inline-flex items-center gap-1 text-[12px]">
                                            <input type="checkbox" name="role_ids[]" value="{{ $r->id }}" @checked(in_array($r->id, $staffRoleIds, true)) class="accent-[#004A85]">
                                            <span>{{ $r->display_name ?? $r->name }}</span>
                                        </label>
                                    @endforeach
                                    <x-button type="submit" variant="outline" size="sm">Lưu</x-button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </x-table>
            </section>
        @endif
    @endif
</div>
@endsection
