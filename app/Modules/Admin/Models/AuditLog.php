<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'admin';
    protected $table = 'audit_logs';

    /**
     * Audit logs are immutable — disable updated_at.
     */
    const UPDATED_AT = null;

    protected $fillable = [
        'admin_user_id',
        'action',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'ip',
        'user_agent',
    ];

    protected $casts = [
        'old_values'  => 'array',
        'new_values'  => 'array',
        'created_at'  => 'datetime',
    ];

    /**
     * Get the admin user who triggered this action.
     * Nullable — some actions are system-initiated.
     */
    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    /**
     * Prevent any update operation — audit logs must be immutable.
     *
     * @throws \RuntimeException
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new \RuntimeException('AuditLog records are immutable and cannot be updated.');
    }

    /**
     * Prevent deletion of audit logs.
     *
     * @throws \RuntimeException
     */
    public function delete(): ?bool
    {
        throw new \RuntimeException('AuditLog records cannot be deleted.');
    }
}
