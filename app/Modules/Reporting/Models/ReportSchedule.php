<?php

namespace App\Modules\Reporting\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ReportSchedule extends Model
{
    use HasUuids;

    protected $connection = 'analytics';

    protected $fillable = [
        'agent_id',
        'type',
        'frequency',
        'parameters',
        'last_run_at',
        'next_run_at',
        'is_active',
    ];

    protected $casts = [
        'parameters'  => 'array',
        'is_active'   => 'boolean',
        'last_run_at' => 'datetime',
        'next_run_at' => 'datetime',
    ];
}
