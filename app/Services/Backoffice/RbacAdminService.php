<?php

namespace App\Services\Backoffice;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RbacAdminService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{name: string, display_name: string, description?: ?string, permission_ids?: list<int>}  $data
     */
    public function createRole(array $data, User $actor, ?Request $request = null): Role
    {
        return DB::transaction(function () use ($data, $actor, $request): Role {
            $role = Role::create([
                'name' => strtolower(trim($data['name'])),
                'display_name' => trim($data['display_name']),
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'is_system' => false,
            ]);

            $permissionIds = array_values(array_unique(array_map('intval', $data['permission_ids'] ?? [])));
            if ($permissionIds !== []) {
                $role->permissions()->sync($permissionIds);
            }

            $this->auditLogger->record(
                $actor,
                'roles',
                'role.created',
                Role::class,
                (int) $role->id,
                null,
                [
                    'name' => $role->name,
                    'display_name' => $role->display_name,
                    'permission_ids' => $permissionIds,
                ],
                $request
            );

            return $role->load('permissions');
        });
    }

    /**
     * @param  list<int>  $permissionIds
     */
    public function syncRolePermissions(Role $role, array $permissionIds, User $actor, ?Request $request = null): Role
    {
        if ($role->name === 'super_admin') {
            throw new InvalidArgumentException('Không được chỉnh sửa tập quyền của vai trò hệ thống super_admin.');
        }

        $cleanIds = array_values(array_unique(array_map('intval', $permissionIds)));
        $oldIds = $role->permissions()->pluck('permissions.id')->map(static fn ($id): int => (int) $id)->all();

        $role->permissions()->sync($cleanIds);

        $this->auditLogger->record(
            $actor,
            'roles',
            'role.permissions_updated',
            Role::class,
            (int) $role->id,
            ['permission_ids' => $oldIds],
            ['permission_ids' => $cleanIds],
            $request
        );

        return $role->fresh('permissions');
    }

    public function deleteRole(Role $role, User $actor, ?Request $request = null): void
    {
        if ($role->is_system || $role->name === 'super_admin') {
            throw new InvalidArgumentException('Không thể xóa vai trò hệ thống mặc định.');
        }

        if ($role->users()->exists()) {
            throw new InvalidArgumentException('Không thể xóa vai trò đang được gán cho nhân sự quản trị. Hãy gỡ vai trò khỏi nhân sự trước.');
        }

        $snapshot = $role->only(['id', 'name', 'display_name']);

        DB::transaction(function () use ($role, $actor, $request, $snapshot): void {
            $id = (int) $role->id;
            $role->permissions()->detach();
            $role->delete();

            $this->auditLogger->record(
                $actor,
                'roles',
                'role.deleted',
                Role::class,
                $id,
                $snapshot,
                null,
                $request
            );
        });
    }

    /**
     * Assign/sync RBAC roles to a staff user (Super Admin only).
     * Enforces Last Super Admin Guard so the system can never lose its last active super_admin.
     *
     * @param  list<int>  $roleIds
     */
    public function assignStaffRoles(
        User $targetUser,
        array $roleIds,
        User $actor,
        ?bool $isActive = null,
        ?Request $request = null
    ): User {
        if (! $actor->hasRole('super_admin')) {
            throw new InvalidArgumentException('Chỉ Super Admin mới có quyền phân bổ vai trò quản trị cho nhân sự.');
        }

        $cleanRoleIds = array_values(array_unique(array_map('intval', $roleIds)));

        return DB::transaction(function () use ($targetUser, $cleanRoleIds, $actor, $isActive, $request): User {
            /** @var User $lockedUser */
            $lockedUser = User::query()
                ->whereKey($targetUser->id)
                ->lockForUpdate()
                ->with('roles')
                ->firstOrFail();

            $superAdminRole = Role::query()->where('name', 'super_admin')->first();
            $currentlySuperAdmin = $lockedUser->roles->contains('name', 'super_admin');
            $willKeepSuperAdmin = $superAdminRole !== null && in_array((int) $superAdminRole->id, $cleanRoleIds, true);
            $willBeActive = $isActive !== null ? $isActive : (bool) $lockedUser->is_active;

            if ($currentlySuperAdmin && (! $willKeepSuperAdmin || ! $willBeActive)) {
                $otherActiveSuperAdmins = User::query()
                    ->where('id', '!=', $lockedUser->id)
                    ->where('is_active', true)
                    ->whereHas('roles', static fn ($q) => $q->where('name', 'super_admin'))
                    ->lockForUpdate()
                    ->count();

                if ($otherActiveSuperAdmins === 0) {
                    throw new InvalidArgumentException('Không thể gỡ quyền super_admin hoặc khóa tài khoản Super Admin hoạt động cuối cùng của hệ thống.');
                }
            }

            $oldRoles = $lockedUser->roles->pluck('name')->values()->all();
            $oldActive = (bool) $lockedUser->is_active;

            $syncData = [];
            $now = now();
            foreach ($cleanRoleIds as $rid) {
                $syncData[$rid] = [
                    'assigned_by' => $actor->id,
                    'created_at' => $now,
                ];
            }

            $lockedUser->roles()->sync($syncData);
            if ($isActive !== null && $oldActive !== $isActive) {
                $lockedUser->update(['is_active' => $isActive]);
            }

            $lockedUser->load('roles');
            $newRoles = $lockedUser->roles->pluck('name')->values()->all();

            $this->auditLogger->record(
                $actor,
                'roles',
                'staff.roles_assigned',
                User::class,
                (int) $lockedUser->id,
                ['roles' => $oldRoles, 'is_active' => $oldActive],
                ['roles' => $newRoles, 'is_active' => (bool) $lockedUser->is_active],
                $request
            );

            return $lockedUser;
        });
    }
}
