<?php

namespace App\Modules\Savings\Enums;

enum SavingsType: string
{
    case BLOCFLEX  = 'blocflex';
    case BLOCLOCK  = 'bloclock';
    case BLOCGOAL  = 'blocgoal';
    case BLOCROUND = 'blocround';
}
