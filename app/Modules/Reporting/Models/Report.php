<?php

namespace App\Modules\Reporting\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    use HasUuids;

    protected $connection = 'analytics';

    protected $fillable = [
        'agent_id',
        'type',
        'status',
        'parameters',
        'file_path',
        'error_message',
    ];

    protected $casts = [
        'parameters' => 'array',
    ];
}
