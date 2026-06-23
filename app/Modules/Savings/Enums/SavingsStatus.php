<?php

namespace App\Modules\Savings\Enums;

enum SavingsStatus: string
{
    case ACTIVE    = 'active';
    case PAUSED    = 'paused';
    case FROZEN    = 'frozen';
    case MATURED   = 'matured';
    case BROKEN    = 'broken';
    case ACHIEVED  = 'achieved';
    case CANCELLED = 'cancelled';
    case CLOSED    = 'closed';
}
