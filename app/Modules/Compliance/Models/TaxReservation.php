<?php

namespace App\Modules\Compliance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * TaxReservation — Holds a reserved tax amount until remittance.
 *
 * Created alongside a TaxEvent when a transaction completes and the computed
 * tax amount must be set aside. This ensures accurate reconciliation between
 * assessed taxes and what has been collected versus remitted.
 *
 * @property float $reserved_amount
 * @property float $released_amount
 * @property float $balance  (reserved - released)
 */
class TaxReservation extends Model
{
    use HasFactory, HasUuids;

    /** @var string */
    protected $connection = 'core';

    /** @var array */
    protected $fillable = [
        'tax_event_id',
        'reserved_amount',
        'released_amount',
        'balance',
    ];

    /** @var array */
    protected $casts = [
        'reserved_amount' => 'decimal:4',
        'released_amount' => 'decimal:4',
        'balance'         => 'decimal:4',
    ];

    /**
     * The tax event this reservation belongs to.
     *
     * @return BelongsTo
     */
    public function taxEvent(): BelongsTo
    {
        return $this->belongsTo(TaxEvent::class, 'tax_event_id');
    }
}
