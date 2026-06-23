<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Resources\AuditLogResource;
use App\Modules\Admin\Services\AuditService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    use ApiResponse;

    public function __construct(protected AuditService $auditService)
    {
    }

    /**
     * List all audit logs with optional filters.
     *
     * Filterable by: action, admin_user_id, subject_type, from, to.
     */
    public function index(Request $request): JsonResponse
    {
        $paginator = $this->auditService->paginated(
            filters: $request->only(['action', 'admin_user_id', 'subject_type', 'from', 'to']),
            perPage: $request->integer('per_page', 25)
        );

        return $this->success(AuditLogResource::collection($paginator));
    }

    /**
     * Get the full audit history for a specific subject resource.
     *
     * e.g. GET /admin/audit-logs/agent/uuid-here
     *
     * @param  string  $subjectType  Short type alias: 'agent', 'kyc_case', 'transaction'
     * @param  string  $subjectId    UUID of the record
     */
    public function forSubject(string $subjectType, string $subjectId): JsonResponse
    {
        // Map short aliases to fully-qualified class names for portability
        $typeMap = [
            'agent'       => \App\Modules\Agent\Models\Agent::class,
            'kyc_case'    => \App\Modules\Agent\Models\KycCase::class,
            'admin_user'  => \App\Modules\Admin\Models\AdminUser::class,
            'system_config' => \App\Modules\Admin\Models\SystemConfig::class,
        ];

        $fqcn = $typeMap[$subjectType] ?? $subjectType;

        $logs = $this->auditService->forSubject($fqcn, $subjectId);

        return $this->success(AuditLogResource::collection($logs));
    }
}
