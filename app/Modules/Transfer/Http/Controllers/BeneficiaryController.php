<?php

namespace App\Modules\Transfer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transfer\Http\Resources\BeneficiaryResource;
use App\Modules\Transfer\Services\BeneficiaryService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CRUD for saved beneficiaries, using BeneficiaryService.
 */
class BeneficiaryController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected BeneficiaryService $beneficiaryService
    ) {}

    /**
     * List saved beneficiaries for the current agent.
     * GET /api/v1/transfers/beneficiaries
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $beneficiaries = $this->beneficiaryService->listForAgent($request->user()->id);

        return $this->success(BeneficiaryResource::collection($beneficiaries));
    }

    /**
     * Save a new beneficiary.
     * POST /api/v1/transfers/beneficiaries
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_code'      => 'required|string|size:3',
            'bank_name'      => 'required|string',
            'account_number' => 'required|string|size:10',
            'account_name'   => 'required|string',
            'nickname'       => 'nullable|string|max:50',
        ]);

        $beneficiary = $this->beneficiaryService->create($request->user()->id, $validated);

        return $this->created(new BeneficiaryResource($beneficiary));
    }

    /**
     * Toggle beneficiary as favorite.
     * PATCH /api/v1/transfers/beneficiaries/{id}/favorite
     *
     * @param  string  $id
     * @param  Request $request
     * @return JsonResponse
     */
    public function toggleFavorite(string $id, Request $request): JsonResponse
    {
        $beneficiary = $this->beneficiaryService->toggleFavorite($request->user()->id, $id);

        return $this->success(new BeneficiaryResource($beneficiary));
    }

    /**
     * Delete a beneficiary.
     * DELETE /api/v1/transfers/beneficiaries/{id}
     *
     * @param  string  $id
     * @param  Request $request
     * @return JsonResponse
     */
    public function destroy(string $id, Request $request): JsonResponse
    {
        $this->beneficiaryService->delete($request->user()->id, $id);

        return $this->noContent();
    }
}
