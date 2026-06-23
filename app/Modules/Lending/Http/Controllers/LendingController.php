<?php

namespace App\Modules\Lending\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Lending\Http\Requests\ApplyForLoanRequest;
use App\Modules\Lending\Http\Requests\InitiateRepaymentRequest;
use App\Modules\Lending\Http\Resources\LoanResource;
use App\Modules\Lending\Repositories\LoanRepositoryInterface;
use App\Modules\Lending\Services\CreditScoringService;
use App\Modules\Lending\Services\LendingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class LendingController extends Controller
{
    public function __construct(
        protected LendingService          $lendingService,
        protected CreditScoringService    $scoringService,
        protected LoanRepositoryInterface $loanRepository
    ) {}

    /**
     * Check if the authenticated agent is eligible for a loan.
     */
    public function checkEligibility(Request $request): JsonResponse
    {
        $agent = $request->user();
        $scoring = $this->scoringService->evaluate($agent);

        return response()->json([
            'status' => 'success',
            'data'   => $scoring
        ]);
    }

    /**
     * List all loans for the authenticated agent.
     */
    public function index(Request $request): JsonResponse
    {
        $agent = $request->user();
        $loans = $this->loanRepository->findByAgent($agent->id, $request->get('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data'   => LoanResource::collection($loans)->response()->getData(true)
        ]);
    }

    /**
     * Apply for a new micro-loan.
     */
    public function applyForLoan(ApplyForLoanRequest $request): JsonResponse
    {
        $agent = $request->user();

        try {
            $loan = $this->lendingService->applyForLoan(
                $agent,
                (float) $request->amount,
                (int) $request->tenure_days
            );

            return response()->json([
                'status'  => 'success',
                'message' => 'Loan application submitted successfully.',
                'data'    => new LoanResource($loan)
            ], 201);
            
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Initiate a manual repayment for a specific loan.
     */
    public function repayLoan(InitiateRepaymentRequest $request, string $id): JsonResponse
    {
        $loan = $this->loanRepository->findById($id);

        if (!$loan || $loan->agent_id !== $request->user()->id) {
            return response()->json(['status' => 'error', 'message' => 'Loan not found.'], 404);
        }

        try {
            $this->lendingService->initiateRepayment($loan, (float) $request->amount);

            return response()->json([
                'status'  => 'success',
                'message' => 'Repayment initiated. Wallet will be debited shortly.'
            ]);
            
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }
}
