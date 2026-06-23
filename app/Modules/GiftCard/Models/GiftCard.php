<?php

namespace App\Modules\GiftCard\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftCard extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'name',
        'category',
        'fixed_amount',
        'rate_multiplier',
        'is_active',
    ];

    protected $casts = [
        'fixed_amount' => 'decimal:4',
        'rate_multiplier' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function inventory(): HasMany
    {
        return $this->hasMany(GiftCardInventory::class);
    }
}
