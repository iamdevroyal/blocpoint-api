<?php

namespace App\Modules\Compliance\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * TaxRemittance — Represents a batched remittance of collected taxes.
 *
 * Admin staff create remittance batches for a given tax type and period.
 * Once submitted to FIRS, the status advances to 'remitted' and all
 * associated TaxEvents are updated accordingly.
 *
 * @property string $tax_type       vat | emtl | digital_gain
 * @property string $status         pending | submitted | remitted
 * @property float  $total_amount
 * @property string $period_start   Y-m-d
 * @property string $period_end     Y-m-d
 */
class TaxRemittance extends Model
{
    use HasFactory, HasUuids;

    /** @var string */
    protected $connection = 'core';

    /** @var array */
    protected $fillable = [
        'tax_type',
        'period_start',
        'period_end',
        'total_amount',
        'status',
        'firs_reference',
        'submitted_at',
    ];

    /** @var array */
    protected $casts = [
        'total_amount' => 'decimal:4',
        'submitted_at' => 'datetime',
        'period_start' => 'date',
        'period_end'   => 'date',
    ];

    /**
     * Determine if this remittance has been submitted to FIRS.
     *
     * @return bool
     */
    public function isSubmitted(): bool
    {
        return in_array($this->status, ['submitted', 'remitted'], true);
    }
}
