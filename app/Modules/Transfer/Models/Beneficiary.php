<?php

namespace App\Modules\Transfer\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Saved bank account recipient for an agent.
 *
 * @property string      $id
 * @property string      $agent_id
 * @property string      $bank_code
 * @property string      $bank_name
 * @property string      $account_number
 * @property string      $account_name
 * @property string|null $nickname
 * @property bool        $is_favorite
 */
class Beneficiary extends Model
{
    use HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'agent_id',
        'bank_code',
        'bank_name',
        'account_number',
        'account_name',
        'nickname',
        'is_favorite',
    ];

    protected $casts = [
        'is_favorite' => 'boolean',
    ];

    /**
     * Get the agent who saved this beneficiary.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get all transfers made to this beneficiary.
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }
}
