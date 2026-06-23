<?php

namespace App\Modules\Compliance\Services;

use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Models\TaxConfiguration;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * TaxComplianceService — Manages agent tax settings and FIRS submission history.
 *
 * Uses the repository pattern for all data access. Handles TIN registration,
 * filing frequency preferences, auto-remittance configuration, and submission listing.
 */
class TaxComplianceService
{
    /**
     * @param  TaxRepositoryInterface  $repository
     */
    public function __construct(
        protected TaxRepositoryInterface $repository
    ) {}

    /**
     * Get the tax configuration for an agent.
     *
     * Creates a default configuration if none exists yet (lazy creation).
     *
     * @param  string  $agentId
     * @return TaxConfiguration
     */
    public function getConfiguration(string $agentId): TaxConfiguration
    {
        return $this->repository->getOrCreateConfig($agentId);
    }

    /**
     * Update the tax settings for an agent.
     *
     * Merges provided data into the agent's configuration record.
     * Creates the record if it doesn't exist yet.
     *
     * @param  string               $agentId
     * @param  array<string, mixed> $data   Validated fields from UpdateTaxSettingsRequest
     * @return TaxConfiguration
     */
    public function updateConfiguration(string $agentId, array $data): TaxConfiguration
    {
        return $this->repository->updateConfig($agentId, $data);
    }

    /**
     * Get all FIRS submissions for a given agent.
     *
     * @param  string  $agentId
     * @return Collection<int, FIRSSubmission>
     */
    public function getSubmissions(string $agentId): Collection
    {
        return $this->repository->getSubmissionsForAgent($agentId);
    }
}
