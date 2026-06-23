<?php

namespace App\Modules\Compliance\Repositories;

use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Models\TaxConfiguration;
use App\Modules\Compliance\Models\TaxEvent;
use App\Modules\Compliance\Models\TaxRecord;
use App\Modules\Compliance\Models\TaxReservation;
use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;


/**
 * EloquentTaxRepository — Eloquent implementation of TaxRepositoryInterface.
 *
 * All queries target the 'core' database connection, which is set
 * on each model. Future microservice extraction swaps only this class.
 */
class EloquentTaxRepository implements TaxRepositoryInterface
{
    // ─── TaxRecord ─────────────────────────────────────────────────────────────

    /**
     * Persist a new taxable income record.
     *
     * @param  array<string, mixed>  $data
     * @return TaxRecord
     */
    public function createRecord(array $data): TaxRecord
    {
        return TaxRecord::create($data);
    }

    /**
     * Retrieve tax records for an agent, optionally scoped to a period.
     *
     * @param  string    $agentId
     * @param  int       $year
     * @param  int|null  $month
     * @return Collection<int, TaxRecord>
     */
    public function getRecordsForAgent(string $agentId, int $year, ?int $month = null): Collection
    {
        return TaxRecord::forAgent($agentId)
            ->forPeriod($year, $month)
            ->latest()
            ->get();
    }

    /**
     * Aggregate income/tax totals for an agent's period.
     * Scopes: monthly (month set), quarterly (quarter set), annual (neither).
     *
     * @param  string   $agentId
     * @param  int      $year
     * @param  int|null $month
     * @param  int|null $quarter
     * @return array{total_income: float, total_tax: float, income_by_type: array, tax_by_type: array}
     */
    public function aggregatePeriod(string $agentId, int $year, ?int $month, ?int $quarter): array
    {
        $query = TaxRecord::forAgent($agentId)->where('period_year', $year);

        if ($month !== null) {
            $query->where('period_month', $month);
        } elseif ($quarter !== null) {
            // Q1=1-3, Q2=4-6, Q3=7-9, Q4=10-12
            $startMonth = ($quarter - 1) * 3 + 1;
            $endMonth   = $startMonth + 2;
            $query->whereBetween('period_month', [$startMonth, $endMonth]);
        }

        $records = $query->get();

        $incomeByType = [];
        $taxByType    = [];

        foreach ($records as $record) {
            $type = $record->income_type;
            $incomeByType[$type] = ($incomeByType[$type] ?? 0) + (float) $record->income_amount;
            $taxByType[$type]    = ($taxByType[$type] ?? 0)    + (float) $record->tax_amount;
        }

        return [
            'total_income'   => array_sum($incomeByType),
            'total_tax'      => array_sum($taxByType),
            'income_by_type' => $incomeByType,
            'tax_by_type'    => $taxByType,
        ];
    }

    // ─── TaxSummary ────────────────────────────────────────────────────────────

    /**
     * Create or update the aggregated TaxSummary for a period.
     *
     * @param  array<string, mixed>  $data
     * @return TaxSummary
     */
    public function upsertSummary(array $data): TaxSummary
    {
        return TaxSummary::updateOrCreate(
            [
                'agent_id'      => $data['agent_id'],
                'period_type'   => $data['period_type'],
                'period_year'   => $data['period_year'],
                'period_month'  => $data['period_month'] ?? null,
                'period_quarter' => $data['period_quarter'] ?? null,
            ],
            $data
        );
    }

    /**
     * Find the TaxSummary for a specific agent and period.
     *
     * @param  string   $agentId
     * @param  string   $periodType
     * @param  int      $year
     * @param  int|null $month
     * @param  int|null $quarter
     * @return TaxSummary|null
     */
    public function findSummary(
        string $agentId,
        string $periodType,
        int    $year,
        ?int   $month   = null,
        ?int   $quarter = null
    ): ?TaxSummary {
        return TaxSummary::forAgent($agentId)
            ->where('period_type', $periodType)
            ->where('period_year', $year)
            ->when($month !== null,   fn ($q) => $q->where('period_month', $month))
            ->when($quarter !== null, fn ($q) => $q->where('period_quarter', $quarter))
            ->first();
    }

    /**
     * Get all TaxSummaries for an agent in a given year.
     *
     * @param  string  $agentId
     * @param  int     $year
     * @return Collection<int, TaxSummary>
     */
    public function getSummariesForYear(string $agentId, int $year): Collection
    {
        return TaxSummary::forAgent($agentId)
            ->where('period_year', $year)
            ->where('period_type', 'monthly')
            ->orderBy('period_month')
            ->get();
    }

    /**
     * Mark TaxSummaries as overdue if they are pending and past the filing deadline.
     * A monthly summary is considered overdue if the following month has already started.
     *
     * @return int  Number of summaries updated.
     */
    public function markOverdueSummaries(): int
    {
        return TaxSummary::where('payment_status', 'pending')
            ->where(function ($q) {
                $q->where('period_year', '<', now()->year)
                  ->orWhere(function ($q2) {
                      $q2->where('period_year', now()->year)
                         ->where('period_month', '<', now()->month - 1);
                  });
            })
            ->update(['payment_status' => 'overdue']);
    }

    // ─── FIRSSubmission ────────────────────────────────────────────────────────

    /**
     * Create a new FIRS remittance submission record.
     *
     * @param  array<string, mixed>  $data
     * @return FIRSSubmission
     */
    public function createSubmission(array $data): FIRSSubmission
    {
        return FIRSSubmission::create($data);
    }

    /**
     * Retrieve all FIRS submissions for an agent.
     *
     * @param  string  $agentId
     * @return Collection<int, FIRSSubmission>
     */
    public function getSubmissionsForAgent(string $agentId): Collection
    {
        return FIRSSubmission::forAgent($agentId)
            ->latest('submitted_at')
            ->get();
    }

    /**
     * {@inheritdoc}
     */
    public function findSubmissionById(string $submissionId): ?FIRSSubmission
    {
        return FIRSSubmission::find($submissionId);
    }

    // ─── TaxConfiguration ──────────────────────────────────────────────────────

    /**
     * Get or lazily create the TaxConfiguration for an agent.
     *
     * @param  string  $agentId
     * @return TaxConfiguration
     */
    public function getOrCreateConfig(string $agentId): TaxConfiguration
    {
        return TaxConfiguration::firstOrCreate(
            ['agent_id' => $agentId],
            [
                'filing_frequency'     => 'monthly',
                'auto_remittance'      => false,
                'notification_enabled' => true,
            ]
        );
    }

    /**
     * Update the TaxConfiguration for an agent.
     *
     * @param  string               $agentId
     * @param  array<string, mixed> $data
     * @return TaxConfiguration
     */
    public function updateConfig(string $agentId, array $data): TaxConfiguration
    {
        $config = $this->getOrCreateConfig($agentId);
        $config->update($data);

        return $config->fresh();
    }

    // ─── Admin Helpers: TaxConfiguration ───────────────────────────────────────

    /**
     * {@inheritdoc}
     */
    public function paginateConfigurations(array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = TaxConfiguration::with('agent')->orderByDesc('created_at');

        if (!empty($filters['agent_id'])) {
            $query->where('agent_id', $filters['agent_id']);
        }

        if (!empty($filters['filing_frequency'])) {
            $query->where('filing_frequency', $filters['filing_frequency']);
        }

        if (array_key_exists('auto_remittance', $filters) && $filters['auto_remittance'] !== null) {
            $query->where('auto_remittance', (bool) $filters['auto_remittance']);
        }

        return $query->paginate($perPage);
    }

    /**
     * {@inheritdoc}
     */
    public function findConfigurationById(string $id): ?TaxConfiguration
    {
        return TaxConfiguration::with('agent')->find($id);
    }

    /**
     * {@inheritdoc}
     */
    public function createConfiguration(string $agentId, array $data): TaxConfiguration
    {
        if (TaxConfiguration::where('agent_id', $agentId)->exists()) {
            throw new \InvalidArgumentException('Tax configuration already exists for this agent.');
        }

        $payload = array_merge(
            [
                'agent_id'              => $agentId,
                'filing_frequency'      => 'monthly',
                'auto_remittance'       => false,
                'notification_enabled'  => true,
            ],
            $data
        );

        /** @var TaxConfiguration $config */
        $config = TaxConfiguration::create($payload);

        return $config->fresh(['agent']);
    }

    /**
     * {@inheritdoc}
     */
    public function updateConfigurationById(string $id, array $data): TaxConfiguration
    {
        /** @var TaxConfiguration $config */
        $config = TaxConfiguration::findOrFail($id);
        $config->update($data);

        return $config->fresh(['agent']);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteConfigurationById(string $id): bool
    {
        /** @var TaxConfiguration $config */
        $config = TaxConfiguration::findOrFail($id);

        return (bool) $config->delete();
    }

    // ─── Admin Helpers: TaxRecord ──────────────────────────────────────────────

    /**
     * {@inheritdoc}
     */
    public function paginateRecords(array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = TaxRecord::with('agent')->orderByDesc('created_at');

        if (!empty($filters['agent_id'])) {
            $query->forAgent($filters['agent_id']);
        }

        if (!empty($filters['income_type'])) {
            $query->byIncomeType($filters['income_type']);
        }

        if (!empty($filters['year'])) {
            $year  = (int) $filters['year'];
            $month = isset($filters['month']) ? (int) $filters['month'] : null;
            $query->forPeriod($year, $month);
        }

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'active') {
                $query->where(function ($q) {
                    $q->whereNull('retain_until')
                        ->orWhere('retain_until', '>', now());
                });
            } elseif ($filters['status'] === 'expired') {
                $query->whereNotNull('retain_until')
                    ->where('retain_until', '<=', now());
            }
        }

        return $query->paginate($perPage);
    }

    /**
     * {@inheritdoc}
     */
    public function findRecordById(string $id): ?TaxRecord
    {
        return TaxRecord::with('agent')->find($id);
    }

    // ─── TaxEvent ──────────────────────────────────────────────────────────────

    /**
     * Persist a new tax event (VAT, EMTL, or digital_gain).
     *
     * {@inheritdoc}
     */
    public function createTaxEvent(array $data): TaxEvent
    {
        return TaxEvent::on('core')->create($data);
    }

    /**
     * Find a tax event by its UUID.
     *
     * {@inheritdoc}
     */
    public function findTaxEvent(string $id): ?TaxEvent
    {
        return TaxEvent::on('core')->find($id);
    }

    /**
     * Update the lifecycle status of a tax event.
     *
     * {@inheritdoc}
     */
    public function updateTaxEventStatus(string $id, string $status): void
    {
        TaxEvent::on('core')->where('id', $id)->update(['status' => $status]);
    }

    /**
     * {@inheritdoc}
     */
    public function voidTaxEvent(string $id): void
    {
        TaxEvent::on('core')->where('id', $id)->update(['status' => TaxEvent::STATUS_VOIDED]);
    }


    /**
     * Paginate tax events with admin filters.
     *
     * {@inheritdoc}
     */
    public function paginateTaxEvents(array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = TaxEvent::on('core')->with('agent')->orderByDesc('created_at');

        if (!empty($filters['agent_id'])) {
            $query->forAgent($filters['agent_id']);
        }

        if (!empty($filters['tax_type'])) {
            $query->byType($filters['tax_type']);
        }

        if (!empty($filters['status'])) {
            $query->byStatus($filters['status']);
        }

        if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
            $query->inPeriod($filters['date_from'], $filters['date_to']);
        }

        return $query->paginate($perPage);
    }

    /**
     * Aggregate total tax collected by type for a date range (admin dashboard).
     *
     * {@inheritdoc}
     */
    public function aggregateTaxEventTotals(string $from, string $to): array
    {
        $rows = TaxEvent::on('core')
            ->selectRaw('tax_type, SUM(tax_amount) as total_amount, COUNT(*) as event_count')
            ->whereBetween('created_at', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->where('status', '!=', TaxEvent::STATUS_VOIDED)
            ->groupBy('tax_type')
            ->get()
            ->keyBy('tax_type');

        return [
            'vat_total'          => (float) ($rows[TaxEvent::TYPE_VAT]?->total_amount ?? 0),
            'emtl_total'         => (float) ($rows[TaxEvent::TYPE_EMTL]?->total_amount ?? 0),
            'digital_gain_total' => (float) ($rows[TaxEvent::TYPE_DIGITAL_GAIN]?->total_amount ?? 0),
            'event_count'        => (int) $rows->sum('event_count'),
        ];
    }

    // ─── TaxReservation ────────────────────────────────────────────────────────

    /**
     * Create a tax reservation for a given tax event.
     *
     * {@inheritdoc}
     */
    public function createTaxReservation(array $data): TaxReservation
    {
        return TaxReservation::on('core')->create($data);
    }
}

