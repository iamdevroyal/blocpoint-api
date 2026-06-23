<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Events\AdminUserCreated;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminService
{
    /**
     * Create a new admin user account.
     *
     * Hashes the password, creates the record, and dispatches AdminUserCreated
     * which triggers an audit log entry.
     *
     * @param  array  $data  name, email, password, role (optional), allowed_ips (optional)
     * @return AdminUser
     *
     * @throws \Illuminate\Validation\ValidationException  If email already exists
     */
    public function createAdminUser(array $data): AdminUser
    {
        if (AdminUser::where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['An admin user with this email already exists.'],
            ]);
        }

        $admin = AdminUser::create([
            'name'     => $data['name'],
            'email'    => $data['email'],
            'password' => Hash::make($data['password']),
            'role'     => $data['role'] ?? 'support',
            'status'   => 'active',
            'allowed_ips' => $data['allowed_ips'] ?? [],
        ]);

        AdminUserCreated::dispatch($admin);

        return $admin;
    }

    /**
     * Update an existing admin user's details.
     *
     * Password is only re-hashed if included in $data.
     *
     * @param  string  $id
     * @param  array   $data  name, email, allowed_ips
     * @return AdminUser
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function updateAdminUser(string $id, array $data): AdminUser
    {
        $admin = AdminUser::findOrFail($id);

        if (isset($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        }

        $admin->update($data);

        return $admin->fresh();
    }

    /**
     * Suspend an admin user, preventing further login.
     *
     * @param  string  $id
     * @return void
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function suspendAdminUser(string $id): void
    {
        AdminUser::findOrFail($id)->update(['status' => 'suspended']);
    }

    /**
     * Reactivate a previously suspended admin user.
     *
     * @param  string  $id
     * @return void
     */
    public function activateAdminUser(string $id): void
    {
        AdminUser::findOrFail($id)->update(['status' => 'active']);
    }

    /**
     * Reset an admin user's password.
     *
     * @param  string  $id
     * @param  string  $newPassword
     * @return void
     */
    public function resetPassword(string $id, string $newPassword): void
    {
        AdminUser::findOrFail($id)->update([
            'password' => Hash::make($newPassword),
        ]);
    }

    /**
     * List admin users with optional filters and pagination.
     *
     * @param  array  $filters  role, status, search (name/email)
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function listAdminUsers(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = AdminUser::with('roles');

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['search'])) {
            $query->where(function ($q) use ($filters) {
                $q->where('name', 'ilike', '%' . $filters['search'] . '%')
                  ->orWhere('email', 'ilike', '%' . $filters['search'] . '%');
            });
        }

        return $query->orderByDesc('created_at')->paginate($perPage);
    }
}
