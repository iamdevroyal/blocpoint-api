<?php

namespace App\Modules\Stablecoin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Country Model
 *
 * Represents a country supported by the BlocPoint platform for remittance.
 * Stored on the `core` PostgreSQL database.
 *
 * @property string $id
 * @property string $name
 * @property string $iso
 * @property string $currency
 * @property string $flag
 * @property string $status
 * @property bool   $is_remittance_enabled
 */
class Country extends Model
{
    use HasUuids;

    protected $connection = 'core';
    protected $table      = 'countries';

    public const STATUS_ACTIVE      = 'active';
    public const STATUS_INACTIVE    = 'inactive';
    public const STATUS_COMING_SOON = 'coming_soon';

    protected $fillable = [
        'name',
        'iso',
        'currency',
        'flag',
        'status',
        'is_remittance_enabled',
    ];

    protected $casts = [
        'is_remittance_enabled' => 'boolean',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * The "booted" method of the model.
     *
     * Bursts the remittance countries cache whenever a country is updated or removed.
     */
    protected static function booted(): void
    {
        $burst = fn () => \Illuminate\Support\Facades\Cache::forget(
            \App\Modules\Stablecoin\Services\RemittanceService::CACHE_KEY_COUNTRIES
        );

        static::saved($burst);
        static::deleted($burst);
    }
}
