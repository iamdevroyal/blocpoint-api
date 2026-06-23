<?php

namespace App\Modules\Compliance\Console\Commands;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Notifications\MonthlySummaryNotification;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Console\Command;

/**
 * SendMonthlySummaryCommand — Sends monthly tax summary emails on the 1st of each month.
 *
 * Scheduled: Monthly, on the 1st day. Sends each agent their previous month's
 * tax summary via MonthlySummaryNotification.
 */
class SendMonthlySummaryCommand extends Command
{
    /** @var string The console command name. */
    protected $signature = 'tax:send-monthly-summaries';

    /** @var string The console command description. */
    protected $description = 'Send monthly tax summary emails to all agents (run on 1st of each month)';

    /**
     * Execute the command.
     *
     * @return int
     */
    public function handle(): int
    {
        // Previous month's period
        $previousMonth = now()->subMonthNoOverflow();
        $year  = $previousMonth->year;
        $month = $previousMonth->month;

        $this->info(sprintf("Sending monthly summaries for period %04d-%02d...", $year, $month));

        // Get all monthly summaries for the previous period
        $summaries = TaxSummary::where('period_type', 'monthly')
            ->where('period_year', $year)
            ->where('period_month', $month)
            ->get();

        $sent = 0;

        foreach ($summaries as $summary) {
            $agent = Agent::find($summary->agent_id);

            if ($agent === null) {
                continue;
            }

            // Only notify agents with notification_enabled
            $config = $agent->taxConfiguration;

            if ($config !== null && ! $config->notification_enabled) {
                continue;
            }

            $agent->notify(new MonthlySummaryNotification($summary));
            $sent++;
        }

        $this->info("Sent monthly tax summaries to {$sent} agent(s).");

        return self::SUCCESS;
    }
}
