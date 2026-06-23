<?php

namespace App\Modules\Compliance\Console\Commands;

use App\Modules\Compliance\Models\TaxConfiguration;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Services\FIRSIntegrationService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * ProcessAutoRemittancesCommand — Automatically submit due tax summaries for auto-remit agents.
 *
 * Behaviour (MVP):
 * - Targets agents whose TaxConfiguration has auto_remittance = true and a valid TIN.
 * - For each such agent, finds pending monthly TaxSummaries whose due date has passed,
 *   and submits remittance to FIRS via FIRSIntegrationService.
 *
 * Due date rule (monthly filers):
 *   period (YYYY-MM) → due at the end of the *following* month.
 *   e.g. 2026-01 → due 2026-02-29; auto-remit runs on or after that date.
 */
class ProcessAutoRemittancesCommand extends Command
{
    /** @var string */
    protected $signature = 'tax:auto-remit-due';

    /** @var string */
    protected $description = 'Automatically remit due tax summaries for agents with auto-remittance enabled';

    public function __construct(
        protected FIRSIntegrationService $firsService
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $now = now();

        $this->info('Processing auto-remittance for due tax summaries...');

        TaxConfiguration::where('auto_remittance', true)
            ->chunkById(100, function ($configs) use ($now) {
                /** @var TaxConfiguration $config */
                foreach ($configs as $config) {
                    if (!$config->hasTin()) {
                        continue;
                    }

                    // Only support monthly filing in MVP
                    if ($config->filing_frequency !== 'monthly') {
                        continue;
                    }

                    $summaries = TaxSummary::forAgent($config->agent_id)
                        ->where('period_type', 'monthly')
                        ->where('payment_status', 'pending')
                        ->get();

                    foreach ($summaries as $summary) {
                        $dueDate = $this->computeDueDate($summary);

                        // Only auto-remit once the due date has passed (or is today)
                        if ($now->lt($dueDate)) {
                            continue;
                        }

                        // Skip if there is already a non-failed submission
                        $hasOpenSubmission = $summary->firsSubmissions()
                            ->whereIn('status', ['pending', 'submitted', 'confirmed'])
                            ->exists();

                        if ($hasOpenSubmission) {
                            continue;
                        }

                        try {
                            $this->info(sprintf(
                                'Auto-remitting tax for agent %s, period %04d-%02d (due %s)',
                                $summary->agent_id,
                                $summary->period_year,
                                $summary->period_month,
                                $dueDate->toDateString()
                            ));

                            $this->firsService->submitRemittance($summary, $config->tin);
                        } catch (\Throwable $e) {
                            Log::error('Auto-remittance failed', [
                                'agent_id'   => $summary->agent_id,
                                'summary_id' => $summary->id,
                                'error'      => $e->getMessage(),
                            ]);

                            $this->error(sprintf(
                                'Auto-remittance failed for agent %s, summary %s: %s',
                                $summary->agent_id,
                                $summary->id,
                                $e->getMessage()
                            ));
                        }
                    }
                }
            });

        $this->info('Auto-remittance processing completed.');

        return self::SUCCESS;
    }

    /**
     * Compute the due date for a monthly TaxSummary.
     *
     * Rule: last day of the month following the summary period.
     *
     * @param  TaxSummary  $summary
     * @return Carbon
     */
    protected function computeDueDate(TaxSummary $summary): Carbon
    {
        $periodStart = Carbon::create($summary->period_year, $summary->period_month ?? 1, 1);

        return $periodStart->copy()->addMonthNoOverflow()->endOfMonth();
    }
}


