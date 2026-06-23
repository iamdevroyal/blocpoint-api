<?php

namespace App\Modules\Admin\Database\Seeders;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * SuperAdminSeeder — seeds an initial super admin account for the admin portal.
 *
 * This seeder is idempotent: it will not create duplicate super admins if run
 * multiple times. The default credentials should be rotated immediately in
 * staging/production via the Admin UI or manual password reset.
 */
class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run(): void
    {
        // Ensure the super_admin role exists (AdminSeeder should already create this).
        /** @var Role $role */
        $role = Role::on('admin')->firstOrCreate(
            ['name' => 'super_admin'],
            [
                'display_name' => 'Super Admin',
                'description'  => 'Full system access — seeded bootstrap account',
            ]
        );

        // Create or update the seeded super admin user.
        /** @var AdminUser $admin */
        $admin = AdminUser::on('admin')->updateOrCreate(
            ['email' => 'superadmin@blocpoint.com'],
            [
                'name'     => 'BlocPoint Super Admin',
                'password' => Hash::make('Superadmin!123'),
                'status'   => 'active',
                'role'     => 'super_admin', // legacy column for backward compat
            ]
        );

        // Ensure the role assignment exists.
        if (!$admin->roles()->where('roles.id', $role->id)->exists()) {
            $admin->roles()->attach($role->id);
        }
    }
}


