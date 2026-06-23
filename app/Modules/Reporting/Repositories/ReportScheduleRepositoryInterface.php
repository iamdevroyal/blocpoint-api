<?php

namespace App\Modules\Reporting\Repositories;

use App\Modules\Reporting\Models\ReportSchedule;
use Illuminate\Database\Eloquent\Collection;

interface ReportScheduleRepositoryInterface
{
    /**
     * Create a new report schedule.
     *
     * @param array $data
     * @return ReportSchedule
     */
    public function create(array $data): ReportSchedule;

    /**
     * Retrieve schedules that are currently due for execution.
     *
     * @return Collection
     */
    public function getDueSchedules(): Collection;

    /**
     * Update the next_run_at timestamp based on the frequency.
     *
     * @param ReportSchedule $schedule
     * @return bool
     */
    public function toggleActiveFlag(string $id, bool $isActive): bool;
}
