<?php

namespace App\Modules\Conversion\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Represents a completed fiat-to-fiat wallet conversion.
 *
 * @property string  $id
 * @property string  $agent_id
 * @property string  $from_currency
 * @property string  $to_currency
 * @property float   $from_amount
 * @property float   $to_amount
 * @property float   $exchange_rate
 * @property float   $fee_amount
 * @property string  $fee_currency
 * @property string  $status
 * @property string  $reference
 */
class ConversionTransaction extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'conversion_transactions';

    protected $fillable = [
        'agent_id',
        'from_currency',
        'to_currency',
        'from_amount',
        'to_amount',
        'exchange_rate',
        'fee_amount',
        'fee_currency',
        'status',
        'reference',
        'idempotency_key',
    ];

    protected $casts = [
        'from_amount'   => 'decimal:4',
        'to_amount'     => 'decimal:4',
        'exchange_rate' => 'decimal:8',
        'fee_amount'    => 'decimal:4',
    ];

    /**
     * Get the agent who performed this conversion.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
