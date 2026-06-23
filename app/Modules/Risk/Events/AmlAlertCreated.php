<?php

namespace App\Modules\Risk\Events;

use App\Modules\Risk\Models\AmlAlert;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AmlAlertCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly AmlAlert $alert
    ) {}
}
