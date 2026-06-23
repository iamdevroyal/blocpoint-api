<?php

namespace App\Modules\Lending\Repositories;

use App\Modules\Lending\Models\Loan;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

interface LoanRepositoryInterface
{
    /**
     * Create a new loan application.
     */
    public function create(array $data): Loan;

    /**
     * Find a loan by its ID.
     */
    public function findById(string $id): ?Loan;

    /**
     * Retrieve paginated loans for a specific agent.
     */
    public function findByAgent(string $agentId, int $perPage = 15): LengthAwarePaginator;

    /**
     * Update the status of a loan.
     */
    public function updateStatus(Loan $loan, string $status): bool;

    /**
     * Find all loans that are overdue (active and past due date).
     */
    public function findOverdueLoans(): Collection;

    /**
     * Retrieve all loans with optional status filtering.
     */
    public function listAll(?string $status = null, int $perPage = 50): LengthAwarePaginator;

    /**
     * Filter loans for admin listing.
     *
     * Supported filters:
     * - status     (string)
     * - agent_id   (string)
     * - overdue    (bool)
     * - min_amount (float)
     * - max_amount (float)
     */
    public function filter(array $filters = [], int $perPage = 50): LengthAwarePaginator;
}
