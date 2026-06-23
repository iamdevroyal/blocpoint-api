<?php

namespace App\Modules\Lending\Models;

use App\Modules\Agent\Models\Agent;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Loan extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'agent_id',
        'amount',
        'interest_rate',
        'total_repayable',
        'tenure_days',
        'due_date',
        'status',
        'disbursement_method',
    ];

    protected $casts = [
        'amount'          => 'decimal:2',
        'interest_rate'   => 'decimal:2',
        'total_repayable' => 'decimal:2',
        'due_date'        => 'datetime',
    ];

    /**
     * Get the agent who owns the loan.
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Get the repayments for the loan.
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }
}
