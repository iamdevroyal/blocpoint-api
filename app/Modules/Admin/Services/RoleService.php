<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Events\RoleAssigned;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\Role;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class RoleService
{
    /**
     * Assign a role to an admin user by slug.
     *
     * Dispatches RoleAssigned event (→ audit log listener).
     *
     * @param  AdminUser  $admin
     * @param  string     $roleSlug  e.g. 'kyc_reviewer'
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException  If role slug not found
     */
    public function assignRole(AdminUser $admin, string $roleSlug): void
    {
        $role = Role::where('name', $roleSlug)->first();

        if (!$role) {
            throw ValidationException::withMessages([
                'role' => ["Role '{$roleSlug}' does not exist."],
            ]);
        }

        // Attach only if not already assigned (prevents duplicate pivots)
        if (!$admin->hasRole($roleSlug)) {
            $admin->roles()->attach($role->id);
            RoleAssigned::dispatch($admin, $role);
        }
    }

    /**
     * Revoke a role from an admin user.
     *
     * @param  AdminUser  $admin
     * @param  string     $roleSlug
     * @return void
     */
    public function revokeRole(AdminUser $admin, string $roleSlug): void
    {
        $role = Role::where('name', $roleSlug)->first();

        if ($role) {
            $admin->roles()->detach($role->id);
        }
    }

    /**
     * Sync (replace) all permissions on a role.
     *
     * Any permissions not in the provided list are removed.
     *
     * @param  Role          $role
     * @param  array<string> $permissionSlugs  e.g. ['agents.view', 'kyc.approve']
     * @return void
     */
    public function syncPermissions(Role $role, array $permissionSlugs): void
    {
        $permissionIds = \App\Modules\Admin\Models\Permission::whereIn('name', $permissionSlugs)
            ->pluck('id')
            ->toArray();

        $role->permissions()->sync($permissionIds);
    }

    /**
     * Check whether an admin user has a specific permission.
     *
     * Super admins bypass all permission checks.
     *
     * @param  AdminUser  $admin
     * @param  string     $permissionSlug  e.g. 'kyc.approve'
     * @return bool
     */
    public function canDo(AdminUser $admin, string $permissionSlug): bool
    {
        return $admin->hasPermission($permissionSlug);
    }

    /**
     * Create a new role.
     *
     * @param  array  $data  name, display_name, description
     * @return Role
     *
     * @throws \Illuminate\Validation\ValidationException  If slug already exists
     */
    public function createRole(array $data): Role
    {
        if (Role::where('name', $data['name'])->exists()) {
            throw ValidationException::withMessages([
                'name' => ["Role '{$data['name']}' already exists."],
            ]);
        }

        return Role::create($data);
    }

    /**
     * List all roles with their permissions eagerly loaded.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function allRoles(): \Illuminate\Database\Eloquent\Collection
    {
        return Role::with('permissions')->orderBy('name')->get();
    }
}
