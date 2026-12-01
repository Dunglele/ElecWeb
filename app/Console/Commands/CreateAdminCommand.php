<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;

class CreateAdminCommand extends Command
{
    protected $signature = 'elecweb:create-admin
        {--email= : Admin email address}
        {--name= : Admin display name}
        {--role=super_admin : RBAC role name (super_admin, catalog_inventory_manager, order_cs_staff, accountant)}
        {--password-stdin : Read password securely from STDIN instead of interactive prompt}';

    protected $description = 'Safely create or promote an ElecWeb HUIT admin account without hardcoded passwords.';

    public function handle(AuditLogger $auditLogger): int
    {
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Admin email'))));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $roleName = trim((string) $this->option('role'));
        $role = Role::where('name', $roleName)->first();
        if (! $role) {
            $this->error("Role '{$roleName}' not found. Run php artisan db:seed --class=RbacSeeder first.");

            return self::FAILURE;
        }

        $name = trim((string) ($this->option('name') ?: $this->ask('Admin display name', 'ElecWeb Admin')));

        if ((bool) $this->option('password-stdin')) {
            $password = rtrim((string) stream_get_contents(STDIN), "\r\n");
        } else {
            $password = (string) $this->secret('Admin password (min 12 chars, mixed case + number)');
            $confirm = (string) $this->secret('Confirm admin password');
            if ($password !== $confirm) {
                $this->error('Password confirmation does not match.');

                return self::FAILURE;
            }
        }

        if (strlen($password) < 12 || ! preg_match('/[A-Z]/', $password) || ! preg_match('/[a-z]/', $password) || ! preg_match('/[0-9]/', $password)) {
            $this->error('Password must be at least 12 characters and include uppercase, lowercase, and numeric characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'account_type' => 'individual',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $user->roles()->syncWithoutDetaching([$role->id]);

        $auditLogger->log('admin.account_provisioned_cli', 'roles', null, User::class, $user->id, null, [
            'email' => $user->email,
            'role' => $role->name,
        ]);

        $this->info("Admin account ready: {$user->email} (role: {$role->name}).");

        return self::SUCCESS;
    }
}
