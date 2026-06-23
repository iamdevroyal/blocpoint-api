<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Waitlist extends Model
{
    use HasFactory, HasUuids;

    /**
     * Waitlist data resides in the admin database.
     */
    protected $connection = 'admin';

    /**
     * The table associated with the model.
     */
    protected $table = 'waitlist';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'email',
        'full_name',
        'platform', // ios, android, web
        'role',     // agent, user
        'status',   // pending, contacted, active
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
