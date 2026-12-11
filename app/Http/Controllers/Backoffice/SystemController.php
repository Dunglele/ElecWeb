<?php

namespace App\Http\Controllers\Backoffice;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\Backoffice\AuditLogger;
use App\Services\Backoffice\RbacAdminService;
use App\Services\Settings\RuntimeSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SystemController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly RbacAdminService $rbacService,
        private readonly RuntimeSettings $runtimeSettings,
    ) {}

    public function roles(): View
    {
        $roles = Role::query()
            ->with(['permissions:id,name,module,action,role_ids'])
            ->withCount(['permissions', 'users'])
            ->orderBy('id')
            ->get()
            ->each(static function (Role $role): void {
                $role->setAttribute('code', $role->name);
            });

        $permissions = Permission::query()->orderBy('module')->orderBy('action')->get();
        $permissionMatrix = $permissions->groupBy('module');

        $staffUsers = User::query()
            ->whereHas('roles')
            ->with('roles:id,name,display_name,user_ids')
            ->orderBy('id')
            ->get(['id', 'name', 'email', 'is_active', 'last_login_at', 'role_ids']);

        return view('admin.system.index', [
            'activeTab' => 'roles',
            'roles' => $roles,
            'permissions' => $permissions,
            'permissionMatrix' => $permissionMatrix,
            'staffUsers' => $staffUsers,
        ]);
    }

    public function storeRole(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[a-z0-9_]+$/', 'unique:roles,name'],
            'display_name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:300'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = $this->rbacService->createRole($validated, $request->user(), $request);

        return redirect('/admin/roles')->with('status', "Đã tạo vai trò mới {$role->display_name}.");
    }

    public function syncRolePermissions(Request $request, Role $role): RedirectResponse
    {
        $validated = $request->validate([
            'permission_ids' => ['required', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        try {
            $this->rbacService->syncRolePermissions($role, $validated['permission_ids'], $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/roles')->withErrors(['role' => $e->getMessage()]);
        }

        return redirect('/admin/roles')->with('status', "Đã cập nhật quyền cho vai trò {$role->display_name}.");
    }

    public function destroyRole(Request $request, Role $role): RedirectResponse
    {
        try {
            $name = $role->display_name;
            $this->rbacService->deleteRole($role, $request->user(), $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/roles')->withErrors(['role' => $e->getMessage()]);
        }

        return redirect('/admin/roles')->with('status', "Đã xóa vai trò {$name}.");
    }

    public function assignStaffRoles(Request $request, User $user): RedirectResponse
    {
        if (! $request->user()->hasRole('super_admin')) {
            abort(403, 'Chỉ Super Admin mới có quyền gán vai trò quản trị cho nhân sự.');
        }

        $validated = $request->validate([
            'role_ids' => ['present', 'array'],
            'role_ids.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $isActive = array_key_exists('is_active', $validated) && $validated['is_active'] !== null
                ? (bool) $validated['is_active']
                : null;

            $this->rbacService->assignStaffRoles($user, $validated['role_ids'], $request->user(), $isActive, $request);
        } catch (InvalidArgumentException $e) {
            return redirect('/admin/roles')->withErrors(['staff' => $e->getMessage()]);
        }

        return redirect('/admin/roles')->with('status', "Đã cập nhật phân quyền cho tài khoản {$user->email}.");
    }

    public function settings(): View
    {
        $settings = DB::table('system_settings')
            ->pluck('value', 'key')
            ->all();

        return view('admin.system.index', [
            'activeTab' => 'settings',
            'settings' => $settings,
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'store_name' => ['required', 'string', 'min:2', 'max:150'],
            'default_vat_rate' => ['required', 'numeric', 'min:0', 'max:0.5'],
            'esd_packaging_fee' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'cod_max_order_amount' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'hotline_technical' => ['required', 'string', 'max:60'],
        ]);

        $oldValues = DB::table('system_settings')
            ->whereIn('key', array_keys($validated))
            ->pluck('value', 'key')
            ->all();

        $meta = [
            'store_name' => ['group' => 'store', 'value_type' => 'string'],
            'hotline_technical' => ['group' => 'store', 'value_type' => 'string'],
            'default_vat_rate' => ['group' => 'pricing', 'value_type' => 'decimal'],
            'esd_packaging_fee' => ['group' => 'pricing', 'value_type' => 'decimal'],
            'cod_max_order_amount' => ['group' => 'pricing', 'value_type' => 'decimal'],
        ];

        foreach ($validated as $key => $val) {
            DB::table('system_settings')->updateOrInsert(
                ['key' => $key],
                [
                    'group' => $meta[$key]['group'],
                    'value' => (string) $val,
                    'value_type' => $meta[$key]['value_type'],
                    'is_public' => true,
                    'updated_by' => $request->user()->id,
                    'updated_at' => now(),
                ]
            );
        }

        // Immediately invalidate shared RuntimeSettings cache so Storefront & Core read fresh values
        $this->runtimeSettings->invalidate();

        $this->auditLogger->record(
            $request->user(),
            'settings',
            'settings.updated',
            'system_settings',
            null,
            $oldValues,
            $validated,
            $request
        );

        return redirect('/admin/settings')->with('status', 'Đã lưu cấu hình hệ thống ElecWeb HUIT.');
    }

    public function auditLogs(): View
    {
        $auditLogs = AuditLog::query()
            ->with('actor:id,name,email')
            ->latest('id')
            ->paginate(25);

        $auditLogs->getCollection()->each(static function (AuditLog $log): void {
            $log->setAttribute('entity_type', $log->auditable_type ?? $log->module);
            $log->setAttribute('entity_id', $log->auditable_id ?? 0);
        });

        return view('admin.system.index', [
            'activeTab' => 'audit_logs',
            'auditLogs' => $auditLogs,
        ]);
    }
}
