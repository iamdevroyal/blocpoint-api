<?php

namespace App\Modules\Savings\Enums;

enum RoundingMode: string
{
    case NEAREST_100  = 'nearest_100';
    case NEAREST_500  = 'nearest_500';
    case FIXED_AMOUNT = 'fixed_amount';
    case PERCENTAGE   = 'percentage';
}
