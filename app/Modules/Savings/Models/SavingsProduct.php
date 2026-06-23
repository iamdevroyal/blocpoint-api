<?php

namespace App\Modules\Savings\Models;

use App\Modules\Savings\Enums\SavingsStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Represents a BlocSave product configuration record.
 *
 * Products: blocflex, bloclock, blocgoal, blocround.
 * Rates and policies are admin-controlled via savings_products table.
 *
 * @property string  $id
 * @property string  $code
 * @property string  $name
 * @property string  $currency
 * @property float   $interest_rate
 * @property string  $interest_type
 * @property string  $accrual_frequency
 * @property string  $payout_frequency
 * @property float   $min_amount
 * @property float|null $max_amount
 * @property array|null $lock_break_policy
 * @property string  $status
 */
class SavingsProduct extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'savings_products';

    protected $fillable = [
        'code',
        'name',
        'currency',
        'interest_rate',
        'interest_type',
        'accrual_frequency',
        'payout_frequency',
        'min_amount',
        'max_amount',
        'lock_break_policy',
        'status',
    ];

    protected $casts = [
        'interest_rate'     => 'float',
        'min_amount'        => 'float',
        'max_amount'        => 'float',
        'lock_break_policy' => 'array',
    ];

    /**
     * Get all vaults associated with this product.
     *
     * @return HasMany
     */
    public function vaults(): HasMany
    {
        return $this->hasMany(SavingsVault::class, 'product_code', 'code');
    }

    /**
     * Check whether this product is active.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
