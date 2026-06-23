<?php

namespace App\Modules\Reporting\Repositories;

use App\Modules\Reporting\Models\Report;
use Illuminate\Pagination\LengthAwarePaginator;

class EloquentReportRepository implements ReportRepositoryInterface
{
    /**
     * Create a new report record.
     *
     * @param array $data
     * @return Report
     */
    public function create(array $data): Report
    {
        return Report::create($data);
    }

    /**
     * Find a report by ID.
     *
     * @param string $id
     * @return Report|null
     */
    public function find(string $id): ?Report
    {
        return Report::find($id);
    }

    /**
     * Update the status and optional file path for a report.
     *
     * @param string $id
     * @param string $status
     * @param string|null $filePath
     * @param string|null $errorMessage
     * @return bool
     */
    public function updateStatus(string $id, string $status, ?string $filePath = null, ?string $errorMessage = null): bool
    {
        $report = $this->find($id);
        
        if (!$report) {
            return false;
        }

        $report->status = $status;
        
        if ($filePath !== null) {
            $report->file_path = $filePath;
        }
        
        if ($errorMessage !== null) {
            $report->error_message = $errorMessage;
        }

        return $report->save();
    }

    /**
     * Retrieve paginated reports for a specific agent.
     *
     * @param string|null $agentId (null for system admin reports)
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginateByAgent(?string $agentId, int $perPage = 15): LengthAwarePaginator
    {
        $query = Report::query();
        
        if ($agentId) {
            $query->where('agent_id', $agentId);
        } else {
            $query->whereNull('agent_id');
        }

        return $query->latest()->paginate($perPage);
    }
}
