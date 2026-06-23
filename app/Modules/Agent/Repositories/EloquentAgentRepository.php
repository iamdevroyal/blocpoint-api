<?php

namespace App\Modules\Agent\Repositories;

use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\AgentProfile;
use App\Modules\Agent\Models\AgentSettings;
use App\Repositories\BaseRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Eloquent implementation of AgentRepositoryInterface.
 *
 * All data access for Agent model flows through this class.
 * Replace with a KotlinAgentRepository if/when the service is extracted.
 */
class EloquentAgentRepository extends BaseRepository implements AgentRepositoryInterface
{
    /**
     * Inject the Agent model as the base repository model.
     *
     * @param  Agent  $model
     */
    public function __construct(Agent $model)
    {
        parent::__construct($model);
    }

    /**
     * Find an agent by their phone number.
     *
     * @param  string  $phone
     * @return Agent|null
     */
    public function findByPhone(string $phone): ?Agent
    {
        return $this->model->where('phone', $phone)->first();
    }

    /**
     * Create a new agent_profiles row for the given agent.
     *
     * Called immediately after agent creation during registration to
     * persist first_name and last_name supplied at sign-up.
     *
     * @param  array  $data  Must include agent_id, first_name, last_name
     * @return AgentProfile
     */
    public function createAgentProfile(array $data): AgentProfile
    {
        return AgentProfile::create($data);
    }

    /**
     * Paginate agents filtered by a given status.
     *
     * @param  string  $status   active|suspended|pending_kyc
     * @param  int     $perPage
     * @return LengthAwarePaginator
     */
    public function findByStatus(string $status, int $perPage = 20): LengthAwarePaginator
    {
        return $this->model
            ->where('status', $status)
            ->with(['tier', 'profile'])
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Paginate all agents with optional search and status filters.
     *
     * Named paginateFiltered to avoid conflict with base RepositoryInterface::paginate().
     *
     * Supported filter keys:
     *   - `search`  (string) partial phone number match
     *   - `status`  (string) agent status filter
     *   - `tier_id` (uuid)   filter by tier
     *
     * @param  array  $filters
     * @param  int    $perPage
     * @return LengthAwarePaginator
     */
    public function paginateFiltered(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        $query = $this->model->with(['tier', 'profile']);

        if (!empty($filters['search'])) {
            $query->search($filters['search']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['tier_id'])) {
            $query->where('tier_id', $filters['tier_id']);
        }

        return $query->latest()->paginate($perPage);
    }

    /**
     * Update an agent's KYC tier in a DB transaction.
     *
     * @param  string  $agentId
     * @param  string  $tierId
     * @return Agent
     */
    public function updateTier(string $agentId, string $tierId): Agent
    {
        return DB::connection('core')->transaction(function () use ($agentId, $tierId) {
            $agent          = $this->findOrFail($agentId);
            $agent->tier_id = $tierId;
            $agent->save();

            return $agent->fresh(['tier']);
        });
    }

    /**
     * Set an agent's status to 'suspended'.
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function suspend(string $agentId): Agent
    {
        $agent = $this->findOrFail($agentId);
        $agent->update(['status' => 'suspended']);

        return $agent->fresh();
    }

    /**
     * Set an agent's status back to 'active'.
     *
     * @param  string  $agentId
     * @return Agent
     */
    public function activate(string $agentId): Agent
    {
        $agent = $this->findOrFail($agentId);
        $agent->update(['status' => 'active']);

        return $agent->fresh();
    }

    /**
     * Find an agent by their unique referral code.
     *
     * @param  string  $referralCode
     * @return Agent|null
     */
    public function findByReferralCode(string $referralCode): ?Agent
    {
        return $this->model->where('referral_code', $referralCode)->first();
    }

    /**
     * Set the referring agent on a newly registered agent.
     *
     * @param  string  $agentId    The new agent's ID
     * @param  string  $referrerId The referrer's agent ID
     * @return void
     */
    public function linkReferrer(string $agentId, string $referrerId): void
    {
        $this->model->where('id', $agentId)->update(['referred_by_id' => $referrerId]);
    }

    /**
     * Get referral stats for a given agent.
     *
     * @param  string  $agentId
     * @return array{total_referrals: int, rewarded_count: int, pending_count: int}
     */
    public function getReferralStats(string $agentId): array
    {
        $total    = $this->model->where('referred_by_id', $agentId)->count();
        $rewarded = $this->model->where('referred_by_id', $agentId)
                                ->whereNotNull('referral_rewarded_at')
                                ->count();

        return [
            'total_referrals' => $total,
            'rewarded_count'  => $rewarded,
            'pending_count'   => $total - $rewarded,
        ];
    }

    /**
     * Stamp referral_rewarded_at to prevent duplicate reward payouts.
     *
     * @param  string  $agentId
     * @return void
     */
    public function markReferralRewarded(string $agentId): void
    {
        $this->model->where('id', $agentId)->update(['referral_rewarded_at' => now()]);
    }

    // ─── Settings ─────────────────────────────────────────────────────────────

    /**
     * Get or create the agent's settings row with sensible defaults.
     *
     * @param  string  $agentId
     * @return AgentSettings
     */
    public function getSettings(string $agentId): AgentSettings
    {
        return AgentSettings::on('core')->firstOrCreate(
            ['agent_id' => $agentId]  // All other columns use DB defaults
        );
    }

    /**
     * Update (or create) the agent's settings row with the given data.
     *
     * @param  string  $agentId
     * @param  array   $data  Subset of settable columns
     * @return AgentSettings
     */
    public function upsertSettings(string $agentId, array $data): AgentSettings
    {
        $settings = $this->getSettings($agentId);
        $settings->update($data);
        return $settings->fresh();
    }

    /**
     * Store a bcrypt-hashed POS PIN for the agent.
     *
     * @param  string  $agentId
     * @param  string  $hashedPin
     * @return void
     */
    public function updatePosPin(string $agentId, string $hashedPin): void
    {
        $settings = $this->getSettings($agentId);
        $settings->update(['pos_pin_hash' => $hashedPin]);
    }

    /**
     * Verify a plain POS PIN against the stored hash.
     *
     * @param  string  $agentId
     * @param  string  $plainPin
     * @return bool
     */
    public function verifyPosPin(string $agentId, string $plainPin): bool
    {
        $settings = AgentSettings::on('core')
            ->where('agent_id', $agentId)
            ->select('pos_pin_hash')
            ->first();

        if (!$settings || !$settings->pos_pin_hash) {
            return false;
        }

        return Hash::check($plainPin, $settings->pos_pin_hash);
    }
}
