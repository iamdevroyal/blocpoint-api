<?php

namespace App\Modules\Reporting\Jobs;

use App\Modules\Reporting\Models\Report;
use App\Modules\Reporting\Repositories\ReportRepositoryInterface;
use App\Modules\Reporting\Services\AnalyticsService;
use App\Modules\Reporting\Services\ExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $reportId;

    /**
     * Create a new job instance.
     *
     * @param string $reportId
     */
    public function __construct(string $reportId)
    {
        $this->reportId = $reportId;
    }

    /**
     * Execute the job.
     */
    public function handle(
        ReportRepositoryInterface $reportRepository,
        AnalyticsService $analyticsService,
        ExportService $exportService
    ): void {
        $report = $reportRepository->find($this->reportId);

        if (!$report) {
            Log::error("GenerateReportJob failed: Report ID {$this->reportId} not found.");
            return;
        }

        try {
            $reportRepository->updateStatus($report->id, 'processing');

            // 1. Fetch parameters
            $params = $report->parameters ?? [];
            $startDate = $params['start_date'] ?? now()->subDays(30)->toDateString();
            $endDate = $params['end_date'] ?? now()->toDateString();

            // 2. Collect Data based on report type
            $type = $report->type ?? 'transactions';
            $data = $analyticsService->getExportData($type, $params, $report->agent_id, $startDate, $endDate);

            // 3. Define Headers & Generate CSV (type-specific headers)
            switch ($type) {
                case 'transfers':
                    $headers = ['Transfer ID', 'Agent ID', 'Txn Type', 'Amount', 'Fee', 'Status', 'Bank Code', 'Account Number', 'Reference', 'Date'];
                    $prefix  = $report->agent_id ? 'agent_transfers' : 'system_transfers';
                    break;
                case 'lending':
                    $headers = ['Loan ID', 'Agent ID', 'Amount', 'Status', 'Due Date', 'Created At'];
                    $prefix  = $report->agent_id ? 'agent_lending' : 'system_lending';
                    break;
                case 'gift_cards':
                    $headers = ['Order ID', 'Agent ID', 'Gift Card ID', 'Status', 'Quantity', 'Total Amount', 'Created At'];
                    $prefix  = $report->agent_id ? 'agent_gift_cards' : 'system_gift_cards';
                    break;
                case 'stablecoins':
                    $headers = ['Order ID', 'Agent ID', 'Asset', 'Side', 'Amount Fiat', 'Amount Crypto', 'Status', 'Created At'];
                    $prefix  = $report->agent_id ? 'agent_stablecoins' : 'system_stablecoins';
                    break;
                case 'transactions':
                default:
                    $headers = ['Transaction ID', 'Agent ID', 'Type', 'Amount', 'Fee', 'Status', 'Reference', 'Date'];
                    $prefix  = $report->agent_id ? 'agent_transactions' : 'system_transactions';
                    break;
            }

            $filePath = $exportService->generateCSV($data, $headers, $prefix);

            // 4. Mark Completed
            $reportRepository->updateStatus($report->id, 'completed', $filePath);

        } catch (\Exception $e) {
            Log::error("GenerateReportJob failed for Report ID {$report->id}: " . $e->getMessage());
            $reportRepository->updateStatus($report->id, 'failed', null, $e->getMessage());
            
            // Re-throw if it needs to trigger queue retry mechanisms
            throw $e;
        }
    }
}
