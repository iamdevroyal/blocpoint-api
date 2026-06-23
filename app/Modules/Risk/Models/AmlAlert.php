<?php

namespace App\Modules\Risk\Models;

use App\Modules\Agent\Models\Agent;
use App\Modules\Transaction\Models\Transaction;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AmlAlert extends Model
{
    use HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'agent_id',
        'transaction_id',
        'alert_type',
        'severity',
        'status',
        'resolution_notes',
        'resolved_by',
    ];

    public function agent()
    {
        return $this->belongsTo(Agent::class);
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class);
    }
}
