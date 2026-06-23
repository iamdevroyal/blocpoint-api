<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Shared Hosting Queue Automation (Every Minute) ──
// Processes the queue in batches and stops when empty to comply with shared hosting limits.
use Illuminate\Support\Facades\Schedule;
Schedule::command('queue:work --stop-when-empty')->everyMinute();
