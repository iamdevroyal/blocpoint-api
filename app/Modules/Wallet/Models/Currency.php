<?php

namespace App\Modules\Wallet\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Represents a supported currency in the BlocPoint system.
 *
 * @property string $currency_code  e.g. NGN, USDT, USDC
 * @property string $name
 * @property string $symbol         e.g. ₦, $
 * @property int    $decimals
 * @property bool   $is_active
 */
class Currency extends Model
{
    protected $connection = 'core';
    protected $table = 'currencies';
    protected $primaryKey = 'currency_code';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'currency_code',
        'name',
        'symbol',
        'decimals',
        'is_active',
    ];

    protected $casts = [
        'decimals'  => 'integer',
        'is_active' => 'boolean',
    ];
}
