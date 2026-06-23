<?php

namespace App\Modules\Reporting\Services;

use App\Modules\Reporting\Models\Report;
use App\Modules\Reporting\Repositories\ReportRepositoryInterface;
use App\Modules\Reporting\Jobs\GenerateReportJob;

class ReportService
{
    protected ReportRepositoryInterface $reportRepository;

    public function __construct(ReportRepositoryInterface $reportRepository)
    {
        $this->reportRepository = $reportRepository;
    }

    /**
     * Request a new report generation.
     *
     * @param array $parameters
     * @param string|null $agentId
     * @param string $type
     * @return Report
     */
    public function requestReport(array $parameters, ?string $agentId = null, string $type = 'transactions'): Report
    {
        // 1. Create the pending report record in the database
        $report = $this->reportRepository->create([
            'agent_id' => $agentId,
            'type' => $type,
            'status' => 'pending',
            'parameters' => $parameters,
        ]);

        // 2. Dispatch a queued job to generate the actual file
        GenerateReportJob::dispatch($report->id);

        return $report;
    }
}
