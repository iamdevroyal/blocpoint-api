<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\KycCase;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    use ApiResponse;

    /**
     * Return a real-time overview of system-wide metrics.
     *
     * Results are cached for 60 seconds to avoid expensive cross-DB
     * queries on every page refresh.
     *
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        $metrics = Cache::remember('admin:dashboard', 60, function () {
            // Queries are wrapped in try/catch to handle cases where domain module
            // tables don't yet exist (e.g. during initial setup or in test environments
            // before the Agent module is fully migrated).
            $agentTotal      = $this->safeCount('core', 'agents');
            $agentActive     = $this->safeCount('core', 'agents', ['status' => 'active']);
            $agentSuspended  = $this->safeCount('core', 'agents', ['status' => 'suspended']);
            $agentPending    = $this->safeCount('core', 'agents', ['status' => 'pending_kyc']);
            $kycPending      = $this->safeCount('core', 'kyc_cases', ['status' => 'pending']);
            $kycApproved     = $this->safeCount('core', 'kyc_cases', ['status' => 'approved']);
            $kycRejected     = $this->safeCount('core', 'kyc_cases', ['status' => 'rejected']);

            return [
                'agents' => [
                    'total'       => $agentTotal,
                    'active'      => $agentActive,
                    'suspended'   => $agentSuspended,
                    'pending_kyc' => $agentPending,
                ],
                'kyc' => [
                    'pending'  => $kycPending,
                    'approved' => $kycApproved,
                    'rejected' => $kycRejected,
                ],
                'system' => [
                    'status'    => 'healthy',
                    'cached_at' => now()->toIso8601String(),
                ],
            ];
        });

        return $this->success($metrics);
    }

    /**
     * Safely count rows from a given table on a specific connection.
     *
     * Returns 0 if the table doesn't exist (e.g. module not yet migrated).
     *
     * @param  string  $connection  Database connection name
     * @param  string  $table       Table name
     * @param  array   $where       Optional WHERE conditions
     * @return int
     */
    private function safeCount(string $connection, string $table, array $where = []): int
    {
        try {
            $query = \Illuminate\Support\Facades\DB::connection($connection)->table($table);
            foreach ($where as $column => $value) {
                $query->where($column, $value);
            }
            return $query->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}
