<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Repositories\WaitlistRepositoryInterface;
use App\Modules\Admin\Models\Waitlist;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

class WaitlistService
{
    /**
     * WaitlistService constructor.
     *
     * @param  WaitlistRepositoryInterface  $waitlistRepository
     */
    public function __construct(
        protected WaitlistRepositoryInterface $waitlistRepository
    ) {
    }

    /**
     * Join the waitlist.
     *
     * @param  array  $data
     * @return Waitlist
     */
    public function join(array $data): Model
    {
        return $this->waitlistRepository->create([
            'email'     => $data['email'],
            'full_name' => $data['full_name'] ?? null,
            'platform'  => $data['platform'] ?? 'web',
            'role'      => $data['role'] ?? 'user',
            'status'    => 'pending',
        ]);
    }

    /**
     * Return a paginated list of waitlist entries with optional filters.
     *
     * @param  array  $filters  Supported keys: search, status, platform, role, per_page
     * @return LengthAwarePaginator
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $perPage = (int) ($filters['per_page'] ?? 25);
        $perPage = min($perPage, 100); // cap at 100

        $query = Waitlist::on('admin')->latest();

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $query->where(function ($q) use ($search) {
                $q->where('email', 'ilike', "%{$search}%")
                  ->orWhere('full_name', 'ilike', "%{$search}%");
            });
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['platform'])) {
            $query->where('platform', $filters['platform']);
        }

        if (!empty($filters['role'])) {
            $query->where('role', $filters['role']);
        }

        return $query->paginate($perPage);
    }

    /**
     * Update the status of a waitlist entry.
     *
     * @param  Waitlist  $waitlist
     * @param  string    $status   pending|contacted|invited|rejected
     * @return Waitlist
     */
    public function updateStatus(Waitlist $waitlist, string $status): Waitlist
    {
        $waitlist->update(['status' => $status]);

        return $waitlist->fresh();
    }
}
