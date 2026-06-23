<?php

namespace App\Modules\Agent\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * KycCase Eloquent Model
 *
 * Represents a KYC verification case submitted by an agent for tier upgrade.
 *
 * @property string       $id
 * @property string       $agent_id
 * @property string       $target_tier_id
 * @property string       $status           pending|approved|rejected
 * @property \Carbon\Carbon|null  $submitted_at
 * @property \Carbon\Carbon|null  $reviewed_at
 * @property string|null  $reviewed_by
 * @property string|null  $rejection_reason
 */
class KycCase extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'kyc_cases';

    protected $fillable = [
        'agent_id',
        'target_tier_id',
        'status',
        'submitted_at',
        'reviewed_at',
        'reviewed_by',
        'rejection_reason',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at'  => 'datetime',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * Get the agent that submitted the case.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get the target tier requested in this KYC case.
     *
     * @return BelongsTo
     */
    public function targetTier(): BelongsTo
    {
        return $this->belongsTo(Tier::class, 'target_tier_id');
    }

    /**
     * Get the documents uploaded for this case.
     *
     * @return HasMany
     */
    public function documents(): HasMany
    {
        return $this->hasMany(KycDocument::class);
    }

    // ─── Query Scopes ─────────────────────────────────────────────────────────

    /**
     * Scope to only pending cases.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to only approved cases.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope to only rejected cases.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeRejected(Builder $query): Builder
    {
        return $query->where('status', 'rejected');
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Determine if this case is awaiting review.
     *
     * @return bool
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Determine if this case has been approved.
     *
     * @return bool
     */
    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    /**
     * Determine if this case has been rejected.
     *
     * @return bool
     */
    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }
}
