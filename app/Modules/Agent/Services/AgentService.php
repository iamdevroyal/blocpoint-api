<?php

namespace App\Modules\Agent\Services;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\AgentSettings;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

/**
 * AgentService — Core agent management service.
 *
 * Handles profile retrieval, updates, and lifecycle operations (suspend/activate).
 * All data access is delegated to the AgentRepository for future extraction.
 */
class AgentService
{
    /**
     * @param  AgentRepositoryInterface  $agentRepository
     */
    public function __construct(
        protected AgentRepositoryInterface $agentRepository
    ) {}

    /**
     * Get the authenticated agent's full profile with tier and profile relations.
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function getProfile(string $agentId): Agent
    {
        return $this->agentRepository->findOrFail($agentId)->load(['tier', 'profile']);
    }

    /**
     * Update an agent's profile information (PII data).
     *
     * Creates the profile record if it doesn't exist yet.
     *
     * @param  string  $agentId
     * @param  array   $data  Validated fields from UpdateProfileRequest
     * @return Agent
     */
    public function updateProfile(string $agentId, array $data): Agent
    {
        $agent = $this->agentRepository->findOrFail($agentId);

        $agent->profile()->updateOrCreate(
            ['agent_id' => $agentId],
            $data
        );

        return $agent->load(['tier', 'profile']);
    }

    /**
     * Suspend an agent, preventing them from transacting.
     *
     * Should be called via admin action only — dispatches no queue job,
     * but should emit an event that the Notification module listens to.
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function suspend(string $agentId): Agent
    {
        return $this->agentRepository->suspend($agentId);
    }

    /**
     * Reactivate a suspended agent.
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function activate(string $agentId): Agent
    {
        return $this->agentRepository->activate($agentId);
    }

    /**
     * Search agents by partial phone number match, with optional status filter.
     *
     * @param  array  $filters   Supported keys: search, status, tier_id
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function search(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->agentRepository->paginateFiltered($filters, $perPage);
    }

    /**
     * Paginate agents filtered by status.
     *
     * @param  string  $status   active|suspended|pending_kyc
     * @param  int     $perPage
     * @return LengthAwarePaginator
     */
    public function getByStatus(string $status, int $perPage = 20): LengthAwarePaginator
    {
        return $this->agentRepository->findByStatus($status, $perPage);
    }

    // ─── Settings ─────────────────────────────────────────────────────────────

    /**
     * Get agent settings, cached for 10 minutes.
     * Bust with bustSettingsCache() after any settings update.
     *
     * @param  string  $agentId
     * @return AgentSettings
     */
    public function getSettings(string $agentId): AgentSettings
    {
        return Cache::remember(
            "agent:{$agentId}:settings",
            600, // 10 minutes
            fn () => $this->agentRepository->getSettings($agentId)
        );
    }

    /**
     * Bust the settings cache for the agent.
     * Called by SettingsController after any successful PUT/POST.
     *
     * @param  string  $agentId
     * @return void
     */
    public function bustSettingsCache(string $agentId): void
    {
        Cache::forget("agent:{$agentId}:settings");
    }
}
