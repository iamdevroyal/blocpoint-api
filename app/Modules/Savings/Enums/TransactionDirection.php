<?php

namespace App\Modules\Savings\Enums;

enum TransactionDirection: string
{
    case CREDIT = 'credit';
    case DEBIT  = 'debit';
}
