<?php

namespace App\Modules\Agent\Models;

use App\Modules\Auth\Models\Device;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Agent Eloquent Model
 *
 * Represents a registered user on the BlocPoint platform.
 * Stored on the `core` PostgreSQL database.
 *
 * @property string   $id
 * @property string   $phone
 * @property string   $pin_hash
 * @property string   $tier_id
 * @property string   $status   active|suspended|pending_kyc|inactive
 */
class Agent extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasUuids;

    protected $connection = 'core';
    protected $table      = 'agents';

    protected $fillable = [
        'phone',
        'pin_hash',
        'tier_id',
        'status',
        'referral_code',
        'referred_by_id',
        'referral_rewarded_at',
    ];

    protected $hidden = [
        'pin_hash',
    ];

    protected $casts = [
        'created_at'           => 'datetime',
        'updated_at'           => 'datetime',
        'referral_rewarded_at' => 'datetime',
    ];

    // ─── Auto-generated Referral Code ─────────────────────────────────────────

    /**
     * Auto-generate a unique referral code when an agent is first created.
     */
    protected static function booted(): void
    {
        static::creating(function (Agent $agent) {
            if (empty($agent->referral_code)) {
                $agent->referral_code = static::generateUniqueReferralCode();
            }
        });
    }

    /**
     * Generate a unique referral code of the format BLOC-XXXXXX.
     *
     * @return string
     */
    public static function generateUniqueReferralCode(): string
    {
        do {
            $code = 'BLOC-' . strtoupper(substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 6));
        } while (static::on('core')->where('referral_code', $code)->exists());

        return $code;
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * Get the tier that the agent belongs to.
     */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(Tier::class);
    }

    /**
     * Get the profile associated with the agent.
     */
    public function profile(): HasOne
    {
        return $this->hasOne(AgentProfile::class);
    }

    /**
     * Get the devices bound to this agent.
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /**
     * Get the agent who referred this agent.
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'referred_by_id');
    }

    /**
     * Get all agents referred by this agent.
     */
    public function referrals(): HasMany
    {
        return $this->hasMany(Agent::class, 'referred_by_id');
    }

    /**
     * Get the KYC cases for this agent.
     */
    public function kycCases(): HasMany
    {
        return $this->hasMany(KycCase::class);
    }

    /**
     * Get the most recent pending KYC case, if any.
     */
    public function pendingKycCase(): HasOne
    {
        return $this->hasOne(KycCase::class)->where('status', 'pending')->latestOfMany();
    }

    /**
     * Get the agent's wallet (cross-module, resolved via DB join — no model import to avoid cycle).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function wallet(): HasOne
    {
        return $this->hasOne(\App\Modules\Wallet\Models\Wallet::class, 'agent_id')
                    ->where('currency', 'NGN');
    }

    // ─── Query Scopes ─────────────────────────────────────────────────────────

    /**
     * Scope a query to only active agents.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope a query to only suspended agents.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopeSuspended(Builder $query): Builder
    {
        return $query->where('status', 'suspended');
    }

    /**
     * Scope a query to agents whose KYC is pending.
     *
     * @param  Builder  $query
     * @return Builder
     */
    public function scopePendingKyc(Builder $query): Builder
    {
        return $query->where('status', 'pending_kyc');
    }

    /**
     * Scope a query to search agents by phone number (partial match).
     *
     * @param  Builder  $query
     * @param  string   $search
     * @return Builder
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        return $query->where('phone', 'like', "%{$search}%");
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Determine if the agent is currently active.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Determine if the agent is currently suspended.
     *
     * @return bool
     */
    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    /**
     * Determine if the agent is awaiting KYC verification.
     *
     * @return bool
     */
    public function isPendingKyc(): bool
    {
        return $this->status === 'pending_kyc';
    }
}
