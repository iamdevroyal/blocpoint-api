<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AssetLot — Tracks a single digital asset acquisition event.
 *
 * Each time an agent buys or receives a stablecoin/crypto asset, a lot is created.
 * Lots are consumed in FIFO order when the agent later disposes of the asset, enabling
 * accurate capital gains calculation.
 *
 * @property string $asset               Ticker symbol, e.g. USDT
 * @property float  $quantity            Total quantity acquired
 * @property float  $unit_cost           NGN cost per unit at acquisition time
 * @property float  $remaining_quantity  Portion not yet disposed
 */
class AssetLot extends Model
{
    use HasFactory, HasUuids;

    /** @var string */
    protected $connection = 'core';

    /** @var array */
    protected $fillable = [
        'agent_id',
        'asset',
        'quantity',
        'unit_cost',
        'remaining_quantity',
        'acquired_at',
    ];

    /** @var array */
    protected $casts = [
        'quantity'           => 'decimal:8',
        'unit_cost'          => 'decimal:4',
        'remaining_quantity' => 'decimal:8',
        'acquired_at'        => 'datetime',
    ];

    /**
     * The agent this lot belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * Calculate the total NGN cost basis for this lot.
     *
     * @return float
     */
    public function getTotalCostAttribute(): float
    {
        return round((float) $this->quantity * (float) $this->unit_cost, 4);
    }

    /**
     * Determine if the lot has been fully consumed.
     *
     * @return bool
     */
    public function isExhausted(): bool
    {
        return (float) $this->remaining_quantity <= 0;
    }
}
