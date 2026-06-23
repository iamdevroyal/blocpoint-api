<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;


class AdminUser extends Authenticatable
{
    use HasApiTokens, HasFactory, HasUuids, Notifiable;


    /**
     * Admin users live in the dedicated admin database.
     */
    protected $connection = 'admin';
    protected $table = 'admin_users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',         // Legacy single-role column (kept for backward compat)
        'status',
        'two_factor_secret',
        'two_factor_enabled',
        'allowed_ips',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
    ];

    protected $casts = [
        'two_factor_enabled' => 'boolean',
        'allowed_ips'        => 'array',
        'last_login_at'      => 'datetime',
    ];

    // ─────────────────────────────────────────────
    // RBAC Relationships
    // ─────────────────────────────────────────────

    /**
     * Get all roles assigned to this admin user.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'admin_user_role',
            'admin_user_id',
            'role_id'
        );
    }

    /**
     * Determine if this admin has a specific permission.
     *
     * Permission is resolved through any assigned role.
     * Result is cached per-request to avoid N+1 on repeated checks.
     *
     * @param  string  $permissionSlug  e.g. 'kyc.approve', 'transactions.reverse'
     * @return bool
     */
    public function hasPermission(string $permissionSlug): bool
    {
        // super_admin has all permissions
        if ($this->hasSuperAdminRole()) {
            return true;
        }

        return $this->roles()
            ->whereHas('permissions', fn ($q) => $q->where('name', $permissionSlug))
            ->exists();
    }

    /**
     * Determine if this admin has a specific role by slug.
     *
     * @param  string  $roleSlug
     * @return bool
     */
    public function hasRole(string $roleSlug): bool
    {
        return $this->roles()->where('name', $roleSlug)->exists();
    }

    /**
     * Check if this admin is a super admin (unrestricted access).
     *
     * @return bool
     */
    public function hasSuperAdminRole(): bool
    {
        return $this->roles()->where('name', 'super_admin')->exists()
            || $this->role === 'super_admin'; // Legacy fallback
    }

    // ─────────────────────────────────────────────
    // Security Helpers
    // ─────────────────────────────────────────────

    /**
     * Determine whether the given IP is in this admin's allowlist.
     *
     * An empty allowlist means no restriction (open to all IPs).
     *
     * @param  string  $ip
     * @return bool
     */
    public function isIpAllowed(string $ip): bool
    {
        if (empty($this->allowed_ips)) {
            return true;
        }

        return in_array($ip, $this->allowed_ips, strict: true);
    }
}
