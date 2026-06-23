<?php

namespace App\Modules\Risk\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class HighRiskTransactionDetected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $transactionId,
        public readonly int $score,
        public readonly array $reasons
    ) {}
}
