<?php

namespace App\Modules\Lending\Repositories;

use App\Modules\Lending\Models\Loan;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class EloquentLoanRepository implements LoanRepositoryInterface
{
    public function create(array $data): Loan
    {
        return Loan::create($data);
    }

    public function findById(string $id): ?Loan
    {
        return Loan::find($id);
    }

    public function findByAgent(string $agentId, int $perPage = 15): LengthAwarePaginator
    {
        return Loan::where('agent_id', $agentId)
            ->with('repayments')
            ->latest()
            ->paginate($perPage);
    }

    public function updateStatus(Loan $loan, string $status): bool
    {
        return $loan->update(['status' => $status]);
    }

    public function findOverdueLoans(): Collection
    {
        return Loan::where('status', 'active')
            ->where('due_date', '<', now())
            ->get();
    }

    public function listAll(?string $status = null, int $perPage = 50): LengthAwarePaginator
    {
        $query = Loan::with('agent')->latest();

        if ($status) {
            $query->where('status', $status);
        }

        return $query->paginate($perPage);
    }

    /**
     * {@inheritdoc}
     */
    public function filter(array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = Loan::with('agent')->latest();

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['agent_id'])) {
            $query->where('agent_id', $filters['agent_id']);
        }

        if (!empty($filters['overdue']) && $filters['overdue']) {
            $query->where('due_date', '<', Carbon::now());
        }

        if (!empty($filters['min_amount'])) {
            $query->where('amount', '>=', (float) $filters['min_amount']);
        }

        if (!empty($filters['max_amount'])) {
            $query->where('amount', '<=', (float) $filters['max_amount']);
        }

        return $query->paginate($perPage);
    }
}
