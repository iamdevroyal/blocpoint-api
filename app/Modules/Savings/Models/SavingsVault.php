<?php

namespace App\Modules\Savings\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Represents a user's savings vault for a specific product.
 *
 * BlocFlex and BlocRound: one vault per agent (enforced by unique index).
 * BlocLock and BlocGoal: one vault per plan (multiple per agent allowed).
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $product_code
 * @property string  $vault_ref
 * @property string  $currency
 * @property float   $available_balance
 * @property float   $locked_balance
 * @property float   $accrued_interest
 * @property float   $paid_interest
 * @property string  $status
 * @property array|null $metadata
 */
class SavingsVault extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'savings_vaults';

    protected $fillable = [
        'agent_id',
        'product_code',
        'vault_ref',
        'currency',
        'available_balance',
        'locked_balance',
        'accrued_interest',
        'paid_interest',
        'status',
        'metadata',
    ];

    protected $casts = [
        'available_balance' => 'float',
        'locked_balance'    => 'float',
        'accrued_interest'  => 'float',
        'paid_interest'     => 'float',
        'metadata'          => 'array',
    ];

    /**
     * The agent who owns this vault.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * The product configuration for this vault.
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(SavingsProduct::class, 'product_code', 'code');
    }

    /**
     * All transactions recorded against this vault.
     *
     * @return HasMany
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(SavingsTransaction::class, 'vault_id');
    }

    /**
     * All interest accrual records for this vault.
     *
     * @return HasMany
     */
    public function interestAccruals(): HasMany
    {
        return $this->hasMany(SavingsInterestAccrual::class, 'vault_id');
    }

    /**
     * The BlocLock plan associated with this vault (if applicable).
     *
     * @return HasOne
     */
    public function lockPlan(): HasOne
    {
        return $this->hasOne(BlocLockPlan::class, 'vault_id');
    }

    /**
     * The BlocGoal plan associated with this vault (if applicable).
     *
     * @return HasOne
     */
    public function goalPlan(): HasOne
    {
        return $this->hasOne(BlocGoalPlan::class, 'vault_id');
    }

    /**
     * Determine whether this vault is currently active.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Accessor to dynamically return historical paid interest if the column is empty.
     * Guarantees accuracy even for vaults created before interest increments were automated.
     */
    public function getPaidInterestAttribute($value): float
    {
        if ($value > 0) {
            return (float) $value;
        }

        return (float) $this->transactions()
            ->where('type', 'interest_credit')
            ->where('status', 'completed')
            ->sum('amount');
    }

    /**
     * Accessor to dynamically return historical accrued interest if the column is empty.
     */
    public function getAccruedInterestAttribute($value): float
    {
        if ($value > 0) {
            return (float) $value;
        }

        return (float) $this->interestAccruals()
            ->where('status', 'pending')
            ->sum('interest_amount');
    }
}
