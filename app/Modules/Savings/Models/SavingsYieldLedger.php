<?php

namespace App\Modules\Savings\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Treasury/provider-side yield allocation record.
 *
 * Tracks the gross yield earned from the treasury partner, the portion
 * distributed to users, and Blocpoint's revenue spread for admin reporting.
 *
 * platform_spread = gross_yield - user_yield
 *
 * @property string  $id
 * @property string  $product_code
 * @property string|null $provider_ref
 * @property string  $allocation_date
 * @property float   $gross_yield
 * @property float   $user_yield
 * @property float   $platform_spread
 * @property string  $status
 * @property array|null $metadata
 */
class SavingsYieldLedger extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'savings_yield_ledger';

    protected $fillable = [
        'product_code',
        'provider_ref',
        'allocation_date',
        'gross_yield',
        'user_yield',
        'platform_spread',
        'status',
        'metadata',
    ];

    protected $casts = [
        'gross_yield'      => 'float',
        'user_yield'       => 'float',
        'platform_spread'  => 'float',
        'allocation_date'  => 'date',
        'metadata'         => 'array',
    ];

    /**
     * The savings product this yield allocation belongs to.
     *
     * @return BelongsTo
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(SavingsProduct::class, 'product_code', 'code');
    }
}
