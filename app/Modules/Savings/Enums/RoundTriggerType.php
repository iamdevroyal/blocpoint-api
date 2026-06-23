<?php

namespace App\Modules\Savings\Enums;

enum RoundTriggerType: string
{
    /** Triggered when a bank/P2P transfer is sent (default ON for new rules). */
    case TRANSFER_OUT  = 'transfer_out';

    /** Triggered after a successful bill payment (airtime, data, cable, electricity). */
    case BILL_PAYMENT  = 'bill_payment';

    /** Triggered on virtual/physical card spend. */
    case CARD_SPEND    = 'card_spend';

    /** Triggered when funds are received into the wallet. */
    case INFLOW        = 'inflow';
}
