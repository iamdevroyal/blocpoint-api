<?php

namespace App\Modules\Stablecoin\Events;

use App\Modules\Stablecoin\Models\StablecoinOrder;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a stablecoin order fails.
 */
class StablecoinOrderFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly StablecoinOrder $order,
        public readonly string          $reason
    ) {}
}
