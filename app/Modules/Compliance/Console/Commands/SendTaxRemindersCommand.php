<?php

namespace App\Modules\Compliance\Console\Commands;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Models\TaxSummary;
use App\Modules\Compliance\Notifications\TaxPaymentReminderNotification;
use Illuminate\Console\Command;

/**
 * SendTaxRemindersCommand — Sends 7-day-before-due tax payment reminders.
 *
 * Scheduled daily. Finds all pending monthly tax summaries whose filing
 * deadline is exactly 7 days away and notifies the corresponding agent.
 *
 * Filing deadline definition: end of the month following the period.
 * e.g., for period 2026-01, deadline is 2026-02-28 → reminder sent on 2026-02-21.
 */
class SendTaxRemindersCommand extends Command
{
    /** @var string The console command name. */
    protected $signature = 'tax:send-reminders';

    /** @var string The console command description. */
    protected $description = 'Send 7-day tax payment reminders to agents with pending summaries';

    /**
     * Execute the command.
     *
     * @return int
     */
    public function handle(): int
    {
        // Target date: 7 days from now (the due date we're reminding about)
        $targetDueDate = now()->addDays(7);

        // A monthly summary's due date = last day of the month after the period month.
        // So we want summaries where: period_month = (targetDueDate->month - 1) % 12
        // and period_year matches (accounting for January roll-over).
        $targetMonth = $targetDueDate->month === 1 ? 12 : $targetDueDate->month - 1;
        $targetYear  = $targetDueDate->month === 1 ? $targetDueDate->year - 1 : $targetDueDate->year;

        $summaries = TaxSummary::where('period_type', 'monthly')
            ->where('period_month', $targetMonth)
            ->where('period_year', $targetYear)
            ->where('payment_status', 'pending')
            ->get();

        $this->info(sprintf("Found %d pending summaries for %04d-%02d.", $summaries->count(), $targetYear, $targetMonth));

        $dueDate = $targetDueDate->endOfMonth()->toDateString();
        $sent    = 0;

        foreach ($summaries as $summary) {
            $agent = Agent::find($summary->agent_id);

            if ($agent === null) {
                continue;
            }

            $agent->notify(new TaxPaymentReminderNotification($summary, $dueDate));
            $sent++;
        }

        $this->info("Sent {$sent} tax payment reminder(s).");

        return self::SUCCESS;
    }
}
