<?php

namespace App\Modules\Savings\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An individual BlocLock commitment plan.
 *
 * Each plan has its own dedicated SavingsVault. A user may hold
 * multiple active plans simultaneously.
 *
 * Status lifecycle:
 *   active  → matured  (ProcessMaturityJob)
 *   active  → broken   (user breaks early — interest forfeited)
 *   active  → cancelled (admin only)
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $vault_id
 * @property string  $plan_ref
 * @property float   $amount
 * @property int     $tenure_days
 * @property \Carbon\Carbon $start_at
 * @property \Carbon\Carbon $matures_at
 * @property float   $interest_rate
 * @property float   $expected_interest
 * @property float|null  $penalty_amount
 * @property float|null  $refund_amount
 * @property array|null $penalty_rule
 * @property string  $status
 * @property \Carbon\Carbon|null $broken_at
 */
class BlocLockPlan extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'bloc_lock_plans';

    protected $fillable = [
        'agent_id',
        'vault_id',
        'plan_ref',
        'amount',
        'tenure_days',
        'start_at',
        'matures_at',
        'interest_rate',
        'expected_interest',
        'penalty_amount',
        'refund_amount',
        'penalty_rule',
        'status',
        'broken_at',
    ];

    protected $casts = [
        'amount'            => 'float',
        'tenure_days'       => 'integer',
        'interest_rate'     => 'float',
        'expected_interest' => 'float',
        'penalty_amount'    => 'float',
        'refund_amount'     => 'float',
        'penalty_rule'      => 'array',
        'start_at'          => 'datetime',
        'matures_at'        => 'datetime',
        'broken_at'         => 'datetime',
    ];

    /**
     * The agent who created this lock plan.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * The vault holding the locked funds.
     *
     * @return BelongsTo
     */
    public function vault(): BelongsTo
    {
        return $this->belongsTo(SavingsVault::class, 'vault_id');
    }

    /**
     * Scope: plans that have passed their maturity date but are not yet processed.
     * Used by ProcessMaturityJob to find eligible plans.
     *
     * @param  Builder $query
     * @return Builder
     */
    public function scopeMatured(Builder $query): Builder
    {
        return $query->where('status', 'active')
                     ->where('matures_at', '<=', now());
    }

    /**
     * Determine if this plan is still active (not matured, broken, or cancelled).
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Compute days remaining until maturity.
     *
     * @return int
     */
    public function daysRemaining(): int
    {
        return max(0, (int) now()->diffInDays($this->matures_at, false));
    }
}
