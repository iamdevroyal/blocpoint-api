<?php

namespace App\Modules\Compliance\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * AssetRealization — Records a disposal event for a digital asset.
 *
 * Created when an agent sells, swaps, or off-ramps a stablecoin/crypto.
 * The gain is computed as: proceeds − cost_basis. A negative gain is a loss.
 * Blocpoint tracks these for annual tax reporting but does NOT auto-deduct tax.
 *
 * @property float $gain  Positive = capital gain, Negative = capital loss
 */
class AssetRealization extends Model
{
    use HasFactory, HasUuids;

    /** @var string */
    protected $connection = 'core';

    /** @var array */
    protected $fillable = [
        'agent_id',
        'asset',
        'quantity',
        'cost_basis',
        'proceeds',
        'gain',
        'transaction_id',
    ];

    /** @var array */
    protected $casts = [
        'quantity'   => 'decimal:8',
        'cost_basis' => 'decimal:4',
        'proceeds'   => 'decimal:4',
        'gain'       => 'decimal:4',
    ];

    /**
     * The agent this realization belongs to.
     *
     * @return BelongsTo
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id');
    }

    /**
     * Determine if this disposal resulted in a gain.
     *
     * @return bool
     */
    public function isGain(): bool
    {
        return (float) $this->gain > 0;
    }

    /**
     * Determine if this disposal resulted in a loss.
     *
     * @return bool
     */
    public function isLoss(): bool
    {
        return (float) $this->gain < 0;
    }
}
