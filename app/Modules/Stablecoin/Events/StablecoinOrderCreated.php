<?php

namespace App\Modules\Stablecoin\Events;

use App\Modules\Stablecoin\Models\StablecoinOrder;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a stablecoin order is created (buy or sell).
 */
class StablecoinOrderCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly StablecoinOrder $order
    ) {}
}
