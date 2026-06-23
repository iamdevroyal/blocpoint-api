<?php

namespace App\Modules\Agent\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AgentProfile Eloquent Model
 *
 * Stores extended profile information for an agent (PII data).
 * Created on first profile update; never auto-created on agent registration.
 *
 * @property string       $id
 * @property string       $agent_id
 * @property string|null  $first_name
 * @property string|null  $last_name
 * @property string|null  $email
 * @property string|null  $bvn         Bank Verification Number (11 digits)
 * @property string|null  $nin         National Identification Number (11 digits)
 * @property string|null  $state
 * @property string|null  $lga         Local Government Area
 * @property string|null  $address
 * @property string|null  $business_name
 */
class AgentProfile extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';
    protected $table      = 'agent_profiles';

    protected $fillable = [
        'agent_id',
        'first_name',
        'last_name',
        'email',
        'bvn',
        'nin',
        'state',
        'lga',
        'address',
        'business_name',
    ];

    protected $hidden = [
        'bvn', // Masked in standard responses — accessed explicitly when needed
        'nin',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────

    /**
     * Get the agent that owns this profile.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    // ─── Accessors ───────────────────────────────────────────────────────────

    /**
     * Get the agent's full display name.
     *
     * Returns "{first_name} {last_name}" if both are set,
     * falls back to whichever part is available, or null if neither is set.
     *
     * @return string|null
     */
    public function getFullNameAttribute(): ?string
    {
        $parts = array_filter([$this->first_name, $this->last_name]);
        return $parts ? implode(' ', $parts) : null;
    }

    /**
     * Get a masked version of the BVN (show only last 4 digits).
     *
     * e.g. "12345678901" → "***-5678901"
     *
     * @return string|null
     */
    public function getMaskedBvnAttribute(): ?string
    {
        if (!$this->bvn) {
            return null;
        }
        return '***-' . substr($this->bvn, -7);
    }

    /**
     * Get a masked version of the NIN (show only last 4 digits).
     *
     * @return string|null
     */
    public function getMaskedNinAttribute(): ?string
    {
        if (!$this->nin) {
            return null;
        }
        return '***-' . substr($this->nin, -7);
    }
}
