<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\AuditLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditService
{
    /**
     * Write an immutable audit log entry.
     *
     * Called by WriteAuditLogListener and directly from services that
     * need fine-grained control over audit metadata.
     *
     * @param  string          $action      Human-readable action: KycApproved, AgentSuspended
     * @param  AdminUser|null  $actor       The admin who performed the action (null = system)
     * @param  Model|null      $subject     The record being acted upon
     * @param  array           $oldValues   State before the action
     * @param  array           $newValues   State after the action
     * @param  Request|null    $request     HTTP request for IP + user-agent capture
     * @return AuditLog
     */
    public function log(
        string $action,
        ?AdminUser $actor = null,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        ?Request $request = null
    ): AuditLog {
        return AuditLog::create([
            'admin_user_id' => $actor?->id,
            'action'        => $action,
            'subject_type'  => $subject ? get_class($subject) : null,
            'subject_id'    => $subject?->getKey(),
            'old_values'    => $oldValues ?: null,
            'new_values'    => $newValues ?: null,
            'ip'            => $request?->ip(),
            'user_agent'    => $request?->userAgent(),
        ]);
    }

    /**
     * Retrieve all audit log entries for a specific resource.
     *
     * Useful for showing the full history of a KYC case, agent account, etc.
     *
     * @param  string  $subjectType  Fully-qualified class name
     * @param  string  $subjectId    UUID of the record
     * @return Collection
     */
    public function forSubject(string $subjectType, string $subjectId): Collection
    {
        return AuditLog::where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->with('adminUser')
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Paginated audit log entries for a specific admin user.
     *
     * @param  string  $adminId
     * @param  int     $perPage
     * @return LengthAwarePaginator
     */
    public function forAdmin(string $adminId, int $perPage = 25): LengthAwarePaginator
    {
        return AuditLog::where('admin_user_id', $adminId)
            ->orderByDesc('created_at')
            ->paginate($perPage);
    }

    /**
     * Paginated audit log with filters and date range.
     *
     * @param  array  $filters  action, admin_user_id, subject_type, from, to
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function paginated(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = AuditLog::with('adminUser')->orderByDesc('created_at');

        if (!empty($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        if (!empty($filters['admin_user_id'])) {
            $query->where('admin_user_id', $filters['admin_user_id']);
        }

        if (!empty($filters['subject_type'])) {
            $query->where('subject_type', $filters['subject_type']);
        }

        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from']);
        }

        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to']);
        }

        return $query->paginate($perPage);
    }
}
