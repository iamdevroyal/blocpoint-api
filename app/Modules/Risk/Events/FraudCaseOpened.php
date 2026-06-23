<?php

namespace App\Modules\Risk\Events;

use App\Modules\Risk\Models\FraudCase;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FraudCaseOpened
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly FraudCase $case
    ) {}
}
