<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'admin';
    protected $table = 'permissions';

    protected $fillable = [
        'name',
        'display_name',
        'module',
        'action',
    ];

    /**
     * Get all roles that have this permission.
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(
            Role::class,
            'role_permission',
            'permission_id',
            'role_id'
        );
    }

    /**
     * Scope by module name.
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @param  string  $module
     */
    public function scopeForModule($query, string $module)
    {
        return $query->where('module', $module);
    }
}
