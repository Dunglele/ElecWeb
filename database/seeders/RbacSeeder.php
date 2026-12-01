<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class RbacSeeder extends Seeder
{
    public function run(): void
    {
        $modules = [
            'dashboard' => ['view'],
            'products' => ['view', 'create', 'update', 'delete', 'export'],
            'categories' => ['view', 'create', 'update', 'delete'],
            'attributes' => ['view', 'create', 'update', 'delete'],
            'brands' => ['view', 'create', 'update', 'delete'],
            'inventory' => ['view', 'create', 'update', 'export'],
            'orders' => ['view', 'update', 'export', 'approve_po'],
            'quotes' => ['view', 'update', 'approve'],
            'rma' => ['view', 'update', 'approve'],
            'customers' => ['view', 'update', 'approve'],
            'promotions' => ['view', 'create', 'update', 'delete'],
            'cms' => ['view', 'create', 'update', 'delete'],
            'roles' => ['view', 'create', 'update', 'delete'],
            'settings' => ['view', 'update'],
            'audit_logs' => ['view'],
        ];

        $permissionIdsByName = [];

        foreach ($modules as $module => $actions) {
            foreach ($actions as $action) {
                $name = "{$module}.{$action}";
                $permission = Permission::updateOrCreate(
                    ['name' => $name],
                    [
                        'module' => $module,
                        'action' => $action,
                        'display_name' => ucfirst(str_replace('_', ' ', $module)).' — '.ucfirst(str_replace('_', ' ', $action)),
                        'description' => "Quyền {$action} trên phân hệ {$module}.",
                    ]
                );
                $permissionIdsByName[$name] = $permission->id;
            }
        }

        $roleDefinitions = [
            'super_admin' => [
                'display_name' => 'Super Admin',
                'description' => 'Toàn quyền vận hành hệ thống ElecWeb HUIT, RBAC, cấu hình và xem Audit Logs.',
                'permissions' => array_keys($permissionIdsByName),
            ],
            'catalog_inventory_manager' => [
                'display_name' => 'Quản lý Catalog / Kho',
                'description' => 'Quản lý sản phẩm, bậc giá, danh mục, thuộc tính, hãng, kho hàng, phiếu nhập và CMS.',
                'permissions' => [
                    'dashboard.view',
                    'products.view', 'products.create', 'products.update', 'products.delete', 'products.export',
                    'categories.view', 'categories.create', 'categories.update', 'categories.delete',
                    'attributes.view', 'attributes.create', 'attributes.update', 'attributes.delete',
                    'brands.view', 'brands.create', 'brands.update', 'brands.delete',
                    'inventory.view', 'inventory.create', 'inventory.update', 'inventory.export',
                    'orders.view',
                    'rma.view',
                    'cms.view', 'cms.create', 'cms.update',
                ],
            ],
            'order_cs_staff' => [
                'display_name' => 'Nhân viên Đơn hàng / CSKH',
                'description' => 'Xử lý đơn hàng, soạn hàng/vận đơn, báo giá RFQ, đổi trả RMA và duyệt xác minh HUIT/B2B.',
                'permissions' => [
                    'dashboard.view',
                    'products.view',
                    'categories.view',
                    'attributes.view',
                    'brands.view',
                    'inventory.view',
                    'orders.view', 'orders.update', 'orders.export',
                    'quotes.view', 'quotes.update', 'quotes.approve',
                    'rma.view', 'rma.update', 'rma.approve',
                    'customers.view', 'customers.update', 'customers.approve',
                    'promotions.view',
                    'cms.view',
                ],
            ],
            'accountant' => [
                'display_name' => 'Kế toán',
                'description' => 'Đối soát thanh toán, hoàn tiền ngoại lệ, xuất hóa đơn VAT, duyệt PO/công nợ, khuyến mãi và xem Audit Logs.',
                'permissions' => [
                    'dashboard.view',
                    'products.view', 'products.export',
                    'categories.view',
                    'brands.view',
                    'inventory.view', 'inventory.export',
                    'orders.view', 'orders.export', 'orders.approve_po',
                    'quotes.view',
                    'rma.view', 'rma.approve',
                    'customers.view', 'customers.update',
                    'promotions.view', 'promotions.create', 'promotions.update',
                    'settings.view',
                    'audit_logs.view',
                ],
            ],
        ];

        $superAdminRole = null;

        foreach ($roleDefinitions as $roleName => $definition) {
            $role = Role::updateOrCreate(
                ['name' => $roleName],
                [
                    'display_name' => $definition['display_name'],
                    'description' => $definition['description'],
                    'is_system' => true,
                ]
            );

            $permIds = array_map(
                fn (string $permName): int => $permissionIdsByName[$permName],
                $definition['permissions']
            );
            $role->permissions()->sync($permIds);

            if ($roleName === 'super_admin') {
                $superAdminRole = $role;
            }
        }

        // Security invariant: NEVER hardcode an admin password in source code.
        // Provision an initial Super Admin only when explicitly supplied via local environment variables.
        $adminEmail = trim((string) env('ELECWEB_ADMIN_EMAIL', ''));
        $adminPassword = (string) env('ELECWEB_ADMIN_PASSWORD', '');

        if ($adminEmail !== '' && $adminPassword !== '' && $superAdminRole !== null) {
            $admin = User::updateOrCreate(
                ['email' => $adminEmail],
                [
                    'name' => (string) env('ELECWEB_ADMIN_NAME', 'ElecWeb Super Admin'),
                    'password' => $adminPassword,
                    'account_type' => 'individual',
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );

            $admin->roles()->syncWithoutDetaching([$superAdminRole->id]);
        }
    }
}
