<?php

namespace App\Modules\Compliance\Services;

use App\Modules\Compliance\Events\IncomeRecorded;
use App\Modules\Compliance\Events\TaxCalculated;
use App\Modules\Compliance\Models\TaxRecord;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * TaxTrackingService — Records taxable income from agent transactions.
 *
 * Called by Transaction, GiftCard, and Stablecoin module listeners
 * whenever a taxable event occurs. Uses the repository pattern for
 * all data access, enabling future microservice extraction.
 */
class TaxTrackingService
{
    /**
     * @param  TaxCalculationService   $calculator
     * @param  TaxRepositoryInterface  $repository
     */
    public function __construct(
        protected TaxCalculationService  $calculator,
        protected TaxRepositoryInterface $repository
    ) {}

    /**
     * Record taxable income from a transaction and dispatch domain events.
     *
     * Creates a TaxRecord via the repository, then fires:
     *  - `IncomeRecorded` → UpdateTaxSummaryListener (re-aggregates monthly summary)
     *  - `TaxCalculated`  → reserved for future audit/notification listeners
     *
     * @param  string  $agentId        UUID of the agent who earned the income
     * @param  string  $transactionId  UUID of the source transaction
     * @param  string  $incomeType     One of TaxCalculationService::INCOME_TYPES
     * @param  float   $amount         Gross income amount in NGN
     * @return TaxRecord
     */
    public function recordIncome(
        string $agentId,
        string $transactionId,
        string $incomeType,
        float  $amount
    ): TaxRecord {
        $calculation = $this->calculator->calculate($incomeType, $amount);

        $record = $this->repository->createRecord([
            'agent_id'       => $agentId,
            'transaction_id' => $transactionId,
            'income_type'    => $incomeType,
            'income_amount'  => $amount,
            'tax_rate'       => $calculation['tax_rate'],
            'tax_amount'     => $calculation['tax_amount'],
            'period_month'   => now()->month,
            'period_year'    => now()->year,
            'retain_until'   => now()->addYears(7), // PRD: 7-year minimum retention
        ]);

        // Dispatch events for downstream processing
        event(new IncomeRecorded($record));
        event(new TaxCalculated($record));

        return $record;
    }

    /**
     * Get all tax records for a specific agent, optionally filtered by period.
     *
     * @param  string    $agentId
     * @param  int       $year
     * @param  int|null  $month   If null, returns the whole year
     * @return Collection<int, TaxRecord>
     */
    public function getRecordsForAgent(string $agentId, int $year, ?int $month = null): Collection
    {
        return $this->repository->getRecordsForAgent($agentId, $year, $month);
    }
}
