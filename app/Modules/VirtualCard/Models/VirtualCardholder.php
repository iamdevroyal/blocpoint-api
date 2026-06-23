<?php

namespace App\Modules\VirtualCard\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a registered card issuing profile for an agent.
 * One cardholder per agent per provider. KYC happens at registration.
 *
 * @property string $id
 * @property string $agent_id
 * @property string $provider
 * @property string $provider_cardholder_id
 * @property string $kyc_status  pending|verified|failed|manual_review
 * @property string $id_type
 * @property string|null $kyc_error_description
 * @property bool   $is_active
 * @property array|null $meta_data
 */
class VirtualCardholder extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'virtual_cardholders';

    public const KYC_PENDING       = 'pending';
    public const KYC_VERIFIED      = 'verified';
    public const KYC_FAILED        = 'failed';
    public const KYC_MANUAL_REVIEW = 'manual_review';

    protected $fillable = [
        'agent_id',
        'provider',
        'provider_cardholder_id',
        'kyc_status',
        'id_type',
        'kyc_error_description',
        'is_active',
        'meta_data',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'meta_data' => 'array',
    ];

    /**
     * The agent who owns this cardholder profile.
     *
     * @return BelongsTo<Agent, VirtualCardholder>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * Virtual cards issued under this cardholder profile.
     *
     * @return HasMany<VirtualCard>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(VirtualCard::class, 'cardholder_id');
    }

    /**
     * Check if this cardholder has passed KYC.
     *
     * @return bool
     */
    public function isVerified(): bool
    {
        return $this->kyc_status === self::KYC_VERIFIED;
    }
}
