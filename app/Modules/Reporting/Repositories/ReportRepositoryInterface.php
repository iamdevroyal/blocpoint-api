<?php

namespace App\Modules\Reporting\Repositories;

use App\Modules\Reporting\Models\Report;
use Illuminate\Pagination\LengthAwarePaginator;

interface ReportRepositoryInterface
{
    /**
     * Create a new report record.
     *
     * @param array $data
     * @return Report
     */
    public function create(array $data): Report;

    /**
     * Find a report by ID.
     *
     * @param string $id
     * @return Report|null
     */
    public function find(string $id): ?Report;

    /**
     * Update the status and optional file path for a report.
     *
     * @param string $id
     * @param string $status
     * @param string|null $filePath
     * @param string|null $errorMessage
     * @return bool
     */
    public function updateStatus(string $id, string $status, ?string $filePath = null, ?string $errorMessage = null): bool;

    /**
     * Retrieve paginated reports for a specific agent.
     *
     * @param string|null $agentId (null for system admin reports)
     * @param int $perPage
     * @return LengthAwarePaginator
     */
    public function paginateByAgent(?string $agentId, int $perPage = 15): LengthAwarePaginator;
}
