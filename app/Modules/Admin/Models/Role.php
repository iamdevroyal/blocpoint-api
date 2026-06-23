<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'admin';
    protected $table = 'roles';

    protected $fillable = [
        'name',
        'display_name',
        'description',
    ];

    /**
     * Get all permissions assigned to this role.
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(
            Permission::class,
            'role_permission',
            'role_id',
            'permission_id'
        );
    }

    /**
     * Get all admin users who have this role.
     */
    public function adminUsers(): BelongsToMany
    {
        return $this->belongsToMany(
            AdminUser::class,
            'admin_user_role',
            'role_id',
            'admin_user_id'
        );
    }

    /**
     * Check if this role has a specific permission.
     *
     * @param  string  $permissionSlug  e.g. 'kyc.approve'
     * @return bool
     */
    public function hasPermission(string $permissionSlug): bool
    {
        return $this->permissions()
            ->where('name', $permissionSlug)
            ->exists();
    }
}
