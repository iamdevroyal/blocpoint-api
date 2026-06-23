<?php

namespace App\Modules\Ledger\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Represents a single account in the chart of accounts.
 * Accounts are the nodes of the double-entry bookkeeping tree.
 *
 * @property string $account_code
 * @property string $name
 * @property string $type  asset|liability|revenue|expense|equity
 * @property string|null $parent_code
 * @property bool $is_active
 */
class Account extends Model
{
    protected $connection = 'core';
    protected $table = 'accounts';
    protected $primaryKey = 'account_code';
    protected $keyType = 'string';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'account_code',
        'name',
        'type',
        'parent_code',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /** Standard account type constants */
    public const TYPE_ASSET     = 'asset';
    public const TYPE_LIABILITY = 'liability';
    public const TYPE_REVENUE   = 'revenue';
    public const TYPE_EXPENSE   = 'expense';
    public const TYPE_EQUITY    = 'equity';

    public const CODE_AGENT_WALLET        = '1000';
    public const CODE_SYSTEM_LIABILITIES  = '2000';
    public const CODE_USD_PAYABLE         = '2100'; // USD held for in-flight remittance orders
    public const CODE_VAT_PAYABLE         = '2200'; // VAT collected, payable to FIRS (PRD §10)
    public const CODE_EMTL_PAYABLE        = '2300'; // EMTL collected, payable to FIRS (PRD §10)
    public const CODE_REVENUE             = '3000';
    public const CODE_FEE_INCOME          = '3100';
    public const CODE_COMMISSION_EXPENSE  = '3200';
    public const CODE_FX_SPREAD           = '3300'; // FX spread on fiat-to-fiat conversions
    public const CODE_TRANSFER_IN         = '4000';
    public const CODE_TRANSFER_OUT        = '4100';
    public const CODE_STABLECOIN_WALLET   = '5000';
    public const CODE_YC_COLLECTION_ASSET = '5100'; // NGN forwarded to YC pending USD credit


    /**
     * Get parent account.
     */
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Account::class, 'parent_code', 'account_code');
    }

    /**
     * Get child accounts.
     */
    public function children(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Account::class, 'parent_code', 'account_code');
    }
}
