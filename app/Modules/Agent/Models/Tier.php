<?php

namespace App\Modules\Agent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tier Eloquent Model
 *
 * Represents a KYC tier in the BlocPoint platform (Tier 1, 2, 3).
 * Each tier unlocks higher transaction limits.
 *
 * @property string  $id
 * @property string  $name
 * @property int     $level            1 = Tier 1, 2 = Tier 2, 3 = Tier 3
 * @property float   $daily_limit
 * @property float   $single_txn_limit
 * @property float   $cash_out_limit
 */
class Tier extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'tiers';

    protected $fillable = [
        'name',
        'level',
        'daily_limit',
        'single_txn_limit',
        'cash_out_limit',
    ];

    protected $casts = [
        'level'            => 'integer',
        'daily_limit'      => 'float',
        'single_txn_limit' => 'float',
        'cash_out_limit'   => 'float',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * Get all agents that belong to this tier.
     *
     * @return HasMany
     */
    public function agents(): HasMany
    {
        return $this->hasMany(Agent::class);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Determine if this tier is higher (more privileges) than another.
     *
     * @param  Tier  $other
     * @return bool
     */
    public function isHigherThan(Tier $other): bool
    {
        return $this->level > $other->level;
    }

    /**
     * Determine if this tier is the immediate next tier above another.
     * Used for KYC upgrade eligibility: agents can only upgrade one level at a time.
     *
     * @param  Tier  $other  The agent's current tier
     * @return bool
     */
    public function isImmediatelyAbove(Tier $other): bool
    {
        return $this->level === ($other->level + 1);
    }

    /**
     * Return the limits for this tier as a named array.
     *
     * @return array<string,float>
     */
    public function limits(): array
    {
        return [
            'daily_limit'      => $this->daily_limit,
            'single_txn_limit' => $this->single_txn_limit,
            'cash_out_limit'   => $this->cash_out_limit,
        ];
    }
}
