<?php

namespace App\Modules\Wallet\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents an agent's wallet for a specific currency.
 * Each agent has one wallet per currency (NGN, USDT, USDC).
 *
 * @property string $id
 * @property string $agent_id
 * @property string $currency
 * @property float  $available_balance
 * @property float  $pending_balance
 * @property string $status  active|frozen|closed
 * @property int    $version  Optimistic locking counter
 */
class Wallet extends Model
{
    use HasUuids;

    protected $connection = 'core';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_FROZEN = 'frozen';
    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'agent_id',
        'currency',
        'wallet_tag',
        'available_balance',
        'pending_balance',
        'status',
        'version',
    ];

    protected $casts = [
        'available_balance' => 'float',
        'pending_balance'   => 'float',
        'version'           => 'integer',
    ];

    /**
     * Get the agent that owns this wallet.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get all holds on this wallet.
     */
    public function holds(): HasMany
    {
        return $this->hasMany(WalletHold::class);
    }

    /**
     * Get only active holds.
     */
    public function activeHolds(): HasMany
    {
        return $this->holds()->where('status', WalletHold::STATUS_ACTIVE);
    }
}
