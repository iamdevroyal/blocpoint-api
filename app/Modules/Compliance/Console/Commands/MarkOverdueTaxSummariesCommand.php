<?php

namespace App\Modules\Compliance\Console\Commands;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Notifications\OverdueTaxAlertNotification;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Console\Command;

/**
 * MarkOverdueTaxSummariesCommand — Marks pending past-due summaries as overdue and notifies agents.
 *
 * Scheduled: Daily. Any TaxSummary that is still 'pending' and whose
 * filing deadline has passed (> month after period end) is marked 'overdue'
 * and the agent receives an OverdueTaxAlertNotification.
 */
class MarkOverdueTaxSummariesCommand extends Command
{
    /** @var string The console command name. */
    protected $signature = 'tax:mark-overdue';

    /** @var string The console command description. */
    protected $description = 'Mark past-due pending tax summaries as overdue and notify agents';

    /**
     * @param  TaxRepositoryInterface  $repository
     */
    public function __construct(
        protected TaxRepositoryInterface $repository
    ) {
        parent::__construct();
    }

    /**
     * Execute the command.
     *
     * @return int
     */
    public function handle(): int
    {
        // Find summaries that will be changed to overdue BEFORE marking them
        $overdueQuery = TaxSummary::where('payment_status', 'pending')
            ->where(function ($q) {
                $q->where('period_year', '<', now()->year)
                  ->orWhere(function ($q2) {
                      // Previous month and earlier are overdue if still pending
                      $q2->where('period_year', now()->year)
                         ->where('period_month', '<', now()->subMonth()->month);
                  });
            });

        $overdueCount = (clone $overdueQuery)->count();

        if ($overdueCount === 0) {
            $this->info('No overdue tax summaries found.');
            return self::SUCCESS;
        }

        $this->info("Marking {$overdueCount} summaries as overdue and notifying agents...");

        // Load them first so we can notify agents
        $overdueSummaries = (clone $overdueQuery)->get();

        // Mark them overdue
        $updated = $this->repository->markOverdueSummaries();

        $this->info("Marked {$updated} summaries as overdue.");

        // Notify agents
        $notified = 0;
        foreach ($overdueSummaries as $summary) {
            $agent = Agent::find($summary->agent_id);
            if ($agent === null) continue;

            $agent->notify(new OverdueTaxAlertNotification($summary));
            $notified++;
        }

        $this->info("Sent overdue alerts to {$notified} agent(s).");

        return self::SUCCESS;
    }
}
