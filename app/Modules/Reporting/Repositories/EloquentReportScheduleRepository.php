<?php

namespace App\Modules\Reporting\Repositories;

use App\Modules\Reporting\Models\ReportSchedule;
use Illuminate\Database\Eloquent\Collection;

class EloquentReportScheduleRepository implements ReportScheduleRepositoryInterface
{
    /**
     * Create a new report schedule.
     *
     * @param array $data
     * @return ReportSchedule
     */
    public function create(array $data): ReportSchedule
    {
        return ReportSchedule::create($data);
    }

    /**
     * Find a report schedule by ID.
     *
     * @param string $id
     * @return ReportSchedule|null
     */
    public function find(string $id): ?ReportSchedule
    {
        return ReportSchedule::find($id);
    }

    /**
     * Retrieve schedules that are currently due for execution.
     *
     * @return Collection
     */
    public function getDueSchedules(): Collection
    {
        return ReportSchedule::where('is_active', true)
            ->where(function ($query) {
                $query->whereNull('next_run_at')
                      ->orWhere('next_run_at', '<=', now());
            })
            ->get();
    }

    /**
     * Update the next_run_at timestamp based on the frequency.
     *
     * @param string $id
     * @param bool $isActive
     * @return bool
     */
    public function toggleActiveFlag(string $id, bool $isActive): bool
    {
        $schedule = $this->find($id);

        if (!$schedule) {
            return false;
        }

        $schedule->is_active = $isActive;
        return $schedule->save();
    }
}
