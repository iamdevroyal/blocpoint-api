<?php

namespace App\Modules\Risk\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RiskRule extends Model
{
    use HasUuids;

    protected $connection = 'core';

    protected $fillable = [
        'name',
        'description',
        'criteria',
        'weight',
        'is_active',
    ];

    protected $casts = [
        'criteria' => 'array',
        'is_active' => 'boolean',
    ];
}
