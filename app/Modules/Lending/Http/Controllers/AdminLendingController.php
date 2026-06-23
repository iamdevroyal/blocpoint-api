<?php

namespace App\Modules\Lending\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Lending\Http\Resources\LoanResource;
use App\Modules\Lending\Repositories\LoanRepositoryInterface;
use App\Modules\Lending\Services\LendingService;
use App\Modules\Admin\Models\AdminUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class AdminLendingController extends Controller
{
    public function __construct(
        protected LendingService          $lendingService,
        protected LoanRepositoryInterface $loanRepository
    ) {}

    /**
     * List all loans, optionally filtered by status.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = array_filter([
            'status'     => $request->query('status'),
            'agent_id'   => $request->query('agent_id'),
            'overdue'    => filter_var($request->query('overdue', false), FILTER_VALIDATE_BOOLEAN),
            'min_amount' => $request->query('min_amount'),
            'max_amount' => $request->query('max_amount'),
        ], fn ($v) => $v !== null && $v !== '');

        $loans = $this->loanRepository->filter($filters, $request->query('per_page', 50));

        return response()->json([
            'status' => 'success',
            'data'   => LoanResource::collection($loans)->response()->getData(true)
        ]);
    }

    /**
     * Retrieve details for a specific loan application.
     */
    public function show(string $id): JsonResponse
    {
        $loan = $this->loanRepository->findById($id);

        if (!$loan) {
            return response()->json(['status' => 'error', 'message' => 'Loan not found.'], 404);
        }

        $loan->load('repayments');

        return response()->json([
            'status' => 'success',
            'data'   => new LoanResource($loan)
        ]);
    }

    /**
     * Admin approves a pending loan application.
     */
    public function approve(string $id): JsonResponse
    {
        $loan = $this->loanRepository->findById($id);

        if (!$loan) {
            return response()->json(['status' => 'error', 'message' => 'Loan not found.'], 404);
        }

        try {
            $updatedLoan = $this->lendingService->approveLoan($loan);

            return response()->json([
                'status'  => 'success',
                'message' => 'Loan approved successfully. Disbursement initiated.',
                'data'    => new LoanResource($updatedLoan)
            ]);
            
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Admin rejects a pending loan application.
     */
    public function reject(string $id): JsonResponse
    {
        $loan = $this->loanRepository->findById($id);

        if (!$loan) {
            return response()->json(['status' => 'error', 'message' => 'Loan not found.'], 404);
        }

        if ($loan->status !== 'pending') {
            return response()->json([
                'status'  => 'error',
                'message' => 'Only pending loans can be rejected.'
            ], 400);
        }

        $this->loanRepository->updateStatus($loan, 'rejected');

        return response()->json([
            'status'  => 'success',
            'message' => 'Loan application rejected.'
        ]);
    }

    /**
     * Admin writes off a loan.
     *
     * POST /api/v1/admin/lending/loans/{id}/write-off
     */
    public function writeOff(Request $request, string $id): JsonResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        if (!$admin || !($admin->hasSuperAdminRole() || $admin->hasRole('finance'))) {
            return response()->json(['status' => 'error', 'message' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $loan = $this->loanRepository->findById($id);

        if (!$loan) {
            return response()->json(['status' => 'error', 'message' => 'Loan not found.'], 404);
        }

        try {
            $writtenOff = $this->lendingService->writeOff($loan, $admin, $validated['reason']);

            return response()->json([
                'status'  => 'success',
                'message' => 'Loan written off successfully.',
                'data'    => new LoanResource($writtenOff),
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
