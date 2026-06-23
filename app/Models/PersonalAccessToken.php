<?php

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Custom PersonalAccessToken using the core database connection.
 *
 * Agent model uses the 'core' connection, so tokens must also
 * be stored and retrieved on the same connection.
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    protected $connection = 'core';
}
