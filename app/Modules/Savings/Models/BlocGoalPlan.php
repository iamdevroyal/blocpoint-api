<?php

namespace App\Modules\Savings\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A named savings goal plan.
 *
 * Each plan has its own dedicated SavingsVault.
 * Users can have multiple active goals simultaneously.
 *
 * auto_save_rule JSON shape:
 * {
 *   "frequency": "weekly",   // daily | weekly | monthly
 *   "amount": 50000,
 *   "day_of_week": 1         // 0=Sunday, 1=Monday ... for weekly
 *                            // or day_of_month (1-28) for monthly
 * }
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $vault_id
 * @property string  $goal_ref
 * @property string  $goal_name
 * @property float   $target_amount
 * @property float   $saved_amount
 * @property string|null $target_date
 * @property bool    $auto_save_enabled
 * @property array|null $auto_save_rule
 * @property string  $status
 */
class BlocGoalPlan extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'bloc_goal_plans';

    protected $fillable = [
        'agent_id',
        'vault_id',
        'goal_ref',
        'goal_name',
        'target_amount',
        'saved_amount',
        'target_date',
        'auto_save_enabled',
        'auto_save_rule',
        'status',
    ];

    protected $casts = [
        'target_amount'     => 'float',
        'saved_amount'      => 'float',
        'auto_save_enabled' => 'boolean',
        'auto_save_rule'    => 'array',
        'target_date'       => 'date',
    ];

    /**
     * The agent who owns this goal.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * The vault holding funds for this goal.
     *
     * @return BelongsTo
     */
    public function vault(): BelongsTo
    {
        return $this->belongsTo(SavingsVault::class, 'vault_id');
    }

    /**
     * Get the progress percentage toward the target amount.
     *
     * @return float  0–100
     */
    public function getProgressPercentageAttribute(): float
    {
        if ($this->target_amount <= 0) {
            return 0.0;
        }

        return min(100.0, round(($this->saved_amount / $this->target_amount) * 100, 2));
    }

    /**
     * Get the remaining amount needed to reach the target.
     *
     * @return float
     */
    public function getRemainingAmountAttribute(): float
    {
        return max(0.0, $this->target_amount - $this->saved_amount);
    }

    /**
     * Determine if this goal has been achieved.
     *
     * @return bool
     */
    public function isAchieved(): bool
    {
        return $this->status === 'achieved' || $this->saved_amount >= $this->target_amount;
    }
}
