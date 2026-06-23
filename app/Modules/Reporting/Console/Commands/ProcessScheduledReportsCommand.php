<?php

namespace App\Modules\Reporting\Console\Commands;

use App\Modules\Reporting\Jobs\GenerateReportJob;
use App\Modules\Reporting\Repositories\ReportRepositoryInterface;
use App\Modules\Reporting\Repositories\ReportScheduleRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessScheduledReportsCommand extends Command
{
    /** @var string */
    protected $signature = 'reporting:process-schedules';

    /** @var string */
    protected $description = 'Process due report schedules and dispatch generation jobs';

    public function __construct(
        protected ReportScheduleRepositoryInterface $scheduleRepository,
        protected ReportRepositoryInterface $reportRepository
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $this->info('Checking for due report schedules...');

        $dueSchedules = $this->scheduleRepository->getDueSchedules();

        if ($dueSchedules->isEmpty()) {
            $this->info('No schedules are currently due.');
            return self::SUCCESS;
        }

        $this->info("Found {$dueSchedules->count()} due schedule(s).");

        foreach ($dueSchedules as $schedule) {
            try {
                // Determine start and end dates based on frequency
                $startDate = $this->calculateStartDateForRange($schedule->frequency);
                $endDate = now()->toDateString();

                // Merge dynamic dates into parameters
                $params = $schedule->parameters ?? [];
                $params['start_date'] = $startDate;
                $params['end_date'] = $endDate;

                // 1. Create the pending Report record
                $report = $this->reportRepository->create([
                    'agent_id'   => $schedule->agent_id,
                    'type'       => $schedule->type,
                    'status'     => 'pending',
                    'parameters' => $params,
                ]);

                // 2. Dispatch GenerateReportJob
                GenerateReportJob::dispatch($report->id);

                // 3. Update Schedule (last_run_at and next_run_at)
                $schedule->last_run_at = now();
                $schedule->next_run_at = $this->calculateNextRunAt($schedule->frequency);
                $schedule->save();

                $this->info("Dispatched report generation for schedule {$schedule->id} ({$schedule->type}).");

            } catch (\Exception $e) {
                Log::error("Failed to process report schedule {$schedule->id}: " . $e->getMessage());
                $this->error("Error processing schedule {$schedule->id}. Check logs.");
            }
        }

        $this->info('Finished processing report schedules.');

        return self::SUCCESS;
    }

    /**
     * Calculate what the start date should be for the report's date range.
     */
    private function calculateStartDateForRange(string $frequency): string
    {
        return match ($frequency) {
            'daily'   => now()->startOfDay()->toDateString(),
            'weekly'  => now()->subWeek()->startOfDay()->toDateString(),
            'monthly' => now()->subMonth()->startOfDay()->toDateString(),
            default   => now()->subDays(30)->startOfDay()->toDateString(),
        };
    }

    /**
     * Calculate the next_run_at timestamp based on frequency.
     */
    private function calculateNextRunAt(string $frequency): Carbon
    {
        $now = now();
        return match ($frequency) {
            'daily'   => $now->addDay(),
            'weekly'  => $now->addWeek(),
            'monthly' => $now->addMonth(),
            default   => $now->addMonth(),
        };
    }
}
