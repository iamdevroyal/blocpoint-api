<?php

namespace App\Modules\Agent\Repositories;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\AgentProfile;
use App\Modules\Agent\Models\AgentSettings;
use App\Repositories\RepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Agent Repository Interface
 *
 * Defines the data access contract for the Agent model.
 * Implement this interface via Eloquent (current) or a remote service (future).
 */
interface AgentRepositoryInterface extends RepositoryInterface
{
    /**
     * Find an agent by their phone number.
     *
     * @param  string  $phone
     * @return Agent|null
     */
    public function findByPhone(string $phone): ?Agent;

    /**
     * Create a new agent profile record.
     *
     * Called during registration to store first_name and last_name.
     *
     * @param  array  $data  agent_id, first_name, last_name
     * @return AgentProfile
     */
    public function createAgentProfile(array $data): AgentProfile;

    /**
     * Filter agents by status with pagination.
     *
     * @param  string  $status   active|suspended|pending_kyc
     * @param  int     $perPage
     * @return LengthAwarePaginator
     */
    public function findByStatus(string $status, int $perPage = 20): LengthAwarePaginator;

    /**
     * Paginate agents with optional search, status, and tier filters.
     *
     * Named paginateFiltered (not paginate) to avoid conflicting with the base
     * RepositoryInterface::paginate(int $perPage) signature.
     *
     * @param  array  $filters   Supported keys: search (phone), status, tier_id
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function paginateFiltered(array $filters = [], int $perPage = 20): LengthAwarePaginator;

    /**
     * Update an agent's KYC tier.
     *
     * @param  string  $agentId
     * @param  string  $tierId
     * @return Agent
     */
    public function updateTier(string $agentId, string $tierId): Agent;

    /**
     * Suspend an agent (set status to 'suspended').
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function suspend(string $agentId): Agent;

    /**
     * Activate an agent (set status back to 'active').
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function activate(string $agentId): Agent;

    /**
     * Find an agent by their unique referral code.
     *
     * @param  string  $referralCode
     * @return Agent|null
     */
    public function findByReferralCode(string $referralCode): ?Agent;

    /**
     * Set the referring agent on a newly registered agent.
     *
     * @param  string  $agentId    The new agent's ID
     * @param  string  $referrerId The referrer's agent ID
     * @return void
     */
    public function linkReferrer(string $agentId, string $referrerId): void;

    /**
     * Get referral stats for a given agent.
     *
     * Returns an array with:
     * - total_referrals (int)
     * - rewarded_count  (int)
     * - pending_count   (int)
     *
     * @param  string  $agentId
     * @return array{total_referrals: int, rewarded_count: int, pending_count: int}
     */
    public function getReferralStats(string $agentId): array;

    /**
     * Stamp the referral_rewarded_at timestamp to prevent double-payout.
     *
     * @param  string  $agentId
     * @return void
     */
    public function markReferralRewarded(string $agentId): void;

    // ─── Settings ─────────────────────────────────────────────────────────────

    /**
     * Get or create the agent's settings row (lazy creation with defaults).
     *
     * @param  string  $agentId
     * @return AgentSettings
     */
    public function getSettings(string $agentId): AgentSettings;

    /**
     * Update (or create) the agent's settings row with the given data.
     *
     * @param  string  $agentId
     * @param  array   $data  Subset of settable columns
     * @return AgentSettings
     */
    public function upsertSettings(string $agentId, array $data): AgentSettings;

    /**
     * Set a new POS PIN hash for the agent.
     *
     * @param  string  $agentId
     * @param  string  $hashedPin  bcrypt hash of the 4-digit POS PIN
     * @return void
     */
    public function updatePosPin(string $agentId, string $hashedPin): void;

    /**
     * Verify the provided plain POS PIN against the stored hash.
     *
     * @param  string  $agentId
     * @param  string  $plainPin
     * @return bool
     */
    public function verifyPosPin(string $agentId, string $plainPin): bool;
}
