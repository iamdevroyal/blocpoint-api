<?php

namespace App\Modules\Compliance\Repositories;

use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Models\TaxConfiguration;
use App\Modules\Compliance\Models\TaxEvent;
use App\Modules\Compliance\Models\TaxRecord;
use App\Modules\Compliance\Models\TaxReservation;
use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Support\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * TaxRepositoryInterface — Data access contract for the Compliance module.
 *
 * Using the repository pattern ensures future extraction to a
 * dedicated microservice only requires swapping the implementation.
 */
interface TaxRepositoryInterface
{
    // ─── TaxRecord ─────────────────────────────────────────────────────────────

    /**
     * Persist a new taxable income record.
     *
     * @param  array<string, mixed>  $data
     * @return TaxRecord
     */
    public function createRecord(array $data): TaxRecord;

    /**
     * Retrieve tax records for an agent, optionally scoped to a period.
     *
     * @param  string    $agentId
     * @param  int       $year
     * @param  int|null  $month  Null returns all months.
     * @return Collection<int, TaxRecord>
     */
    public function getRecordsForAgent(string $agentId, int $year, ?int $month = null): Collection;

    /**
     * Aggregate income/tax totals for an agent's period.
     *
     * @param  string   $agentId
     * @param  int      $year
     * @param  int|null $month
     * @param  int|null $quarter
     * @return array{total_income: float, total_tax: float, income_by_type: array, tax_by_type: array}
     */
    public function aggregatePeriod(string $agentId, int $year, ?int $month, ?int $quarter): array;

    // ─── TaxSummary ────────────────────────────────────────────────────────────

    /**
     * Create or update the aggregated TaxSummary for a period.
     *
     * @param  array<string, mixed>  $data
     * @return TaxSummary
     */
    public function upsertSummary(array $data): TaxSummary;

    /**
     * Find the TaxSummary for a specific agent and period.
     *
     * @param  string   $agentId
     * @param  string   $periodType  'monthly', 'quarterly', or 'annual'
     * @param  int      $year
     * @param  int|null $month
     * @param  int|null $quarter
     * @return TaxSummary|null
     */
    public function findSummary(
        string $agentId,
        string $periodType,
        int    $year,
        ?int   $month    = null,
        ?int   $quarter  = null
    ): ?TaxSummary;

    /**
     * Get all TaxSummaries for an agent in a given year.
     *
     * @param  string  $agentId
     * @param  int     $year
     * @return Collection<int, TaxSummary>
     */
    public function getSummariesForYear(string $agentId, int $year): Collection;

    /**
     * Mark overdue TaxSummaries (past filing deadline, still pending).
     *
     * @return int  Number of summaries updated.
     */
    public function markOverdueSummaries(): int;

    // ─── FIRSSubmission ────────────────────────────────────────────────────────

    /**
     * Create a new FIRS remittance submission record.
     *
     * @param  array<string, mixed>  $data
     * @return FIRSSubmission
     */
    public function createSubmission(array $data): FIRSSubmission;

    /**
     * Retrieve all FIRS submissions for an agent.
     *
     * @param  string  $agentId
     * @return Collection<int, FIRSSubmission>
     */
    public function getSubmissionsForAgent(string $agentId): Collection;

    /**
     * Find a FIRS submission by its ID.
     *
     * @param  string $submissionId
     * @return FIRSSubmission|null
     */
    public function findSubmissionById(string $submissionId): ?FIRSSubmission;

    // ─── TaxConfiguration ──────────────────────────────────────────────────────

    /**
     * Get or lazily create the TaxConfiguration for an agent.
     *
     * @param  string  $agentId
     * @return TaxConfiguration
     */
    public function getOrCreateConfig(string $agentId): TaxConfiguration;

    /**
     * Update the TaxConfiguration for an agent.
     *
     * @param  string               $agentId
     * @param  array<string, mixed> $data
     * @return TaxConfiguration
     */
    public function updateConfig(string $agentId, array $data): TaxConfiguration;

    // ─── Admin Helpers: TaxConfiguration ───────────────────────────────────────

    /**
     * Paginate tax configurations with optional filters.
     *
     * @param  array<string, mixed> $filters
     * @param  int                  $perPage
     * @return LengthAwarePaginator
     */
    public function paginateConfigurations(array $filters = [], int $perPage = 25): LengthAwarePaginator;

    /**
     * Find a tax configuration by its ID.
     *
     * @param  string $id
     * @return TaxConfiguration|null
     */
    public function findConfigurationById(string $id): ?TaxConfiguration;

    /**
     * Create a new tax configuration for an agent.
     *
     * @param  string               $agentId
     * @param  array<string, mixed> $data
     * @return TaxConfiguration
     */
    public function createConfiguration(string $agentId, array $data): TaxConfiguration;

    /**
     * Update a tax configuration by its ID.
     *
     * @param  string               $id
     * @param  array<string, mixed> $data
     * @return TaxConfiguration
     */
    public function updateConfigurationById(string $id, array $data): TaxConfiguration;

    /**
     * Delete a tax configuration by its ID.
     *
     * @param  string $id
     * @return bool
     */
    public function deleteConfigurationById(string $id): bool;

    // ─── Admin Helpers: TaxRecord ──────────────────────────────────────────────

    /**
     * Paginate tax records with admin filters.
     *
     * @param  array<string, mixed> $filters
     * @param  int                  $perPage
     * @return LengthAwarePaginator
     */
    public function paginateRecords(array $filters = [], int $perPage = 50): LengthAwarePaginator;

    /**
     * Find a tax record by its ID.
     *
     * @param  string $id
     * @return TaxRecord|null
     */
    public function findRecordById(string $id): ?TaxRecord;

    // ─── TaxEvent ──────────────────────────────────────────────────────────────

    /**
     * Persist a new tax event (VAT, EMTL, or digital gain assessment).
     *
     * @param  array<string, mixed>  $data
     * @return TaxEvent
     */
    public function createTaxEvent(array $data): TaxEvent;

    /**
     * Find a tax event by its UUID.
     *
     * @param  string  $id
     * @return TaxEvent|null
     */
    public function findTaxEvent(string $id): ?TaxEvent;

    /**
     * Update the lifecycle status of a tax event.
     *
     * @param  string  $id      UUID of the TaxEvent
     * @param  string  $status  assessed | reserved | remitted | reported_only | voided
     * @return void
     */
    public function updateTaxEventStatus(string $id, string $status): void;

    /**
     * Void a tax event (marks as voided if currently assessed or reserved).
     *
     * @param  string $id
     * @return void
     */
    public function voidTaxEvent(string $id): void;


    /**
     * Paginate tax events for admin with optional filters.
     *
     * Supported filters: agent_id, tax_type, status, date_from, date_to.
     *
     * @param  array<string, mixed>  $filters
     * @param  int                   $perPage
     * @return LengthAwarePaginator
     */
    public function paginateTaxEvents(array $filters = [], int $perPage = 50): LengthAwarePaginator;

    /**
     * Aggregate total tax collected by type for a date range (admin dashboard).
     *
     * @param  string  $from  Y-m-d
     * @param  string  $to    Y-m-d
     * @return array{vat_total: float, emtl_total: float, digital_gain_total: float, event_count: int}
     */
    public function aggregateTaxEventTotals(string $from, string $to): array;

    // ─── TaxReservation ────────────────────────────────────────────────────────

    /**
     * Create a tax reservation for a given tax event.
     *
     * @param  array<string, mixed>  $data
     * @return TaxReservation
     */
    public function createTaxReservation(array $data): TaxReservation;
}
