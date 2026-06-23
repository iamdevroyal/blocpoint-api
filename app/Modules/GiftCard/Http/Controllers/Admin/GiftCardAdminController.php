<?php

namespace App\Modules\GiftCard\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\GiftCard\Http\Resources\GiftCardOrderResource;
use App\Modules\GiftCard\Repositories\GiftCardRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GiftCardAdminController extends Controller
{
    public function __construct(
        protected GiftCardRepositoryInterface $giftCardRepository
    ) {}

    /**
     * List all gift cards including inactive ones.
     *
     * GET /api/v1/admin/gift-cards
     */
    public function index(): JsonResponse
    {
        $cards = $this->giftCardRepository->getAdminCatalog();

        return response()->json([
            'status' => 'success',
            'data'   => $cards,
        ]);
    }

    /**
     * Create a new gift card product.
     *
     * POST /api/v1/admin/gift-cards
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:100'],
            'category'        => ['required', 'string', 'max:50'],
            'fixed_amount'    => ['nullable', 'numeric', 'min:100'],
            'rate_multiplier' => ['required', 'numeric', 'min:0.01'],
            'is_active'       => ['boolean'],
        ]);

        $card = $this->giftCardRepository->createCard($validated);

        return response()->json([
            'status'  => 'success',
            'message' => 'Gift card created successfully.',
            'data'    => $card,
        ], 201);
    }

    /**
     * Upload inventory (card codes) for a specific gift card.
     * Each entry in `codes` can have `code` (required) and `pin` (optional).
     *
     * POST /api/v1/admin/gift-cards/{id}/upload-inventory
     */
    public function uploadInventory(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'codes'         => ['required', 'array', 'min:1'],
            'codes.*.code'  => ['required', 'string'],
            'codes.*.pin'   => ['nullable', 'string'],
        ]);

        $result = $this->giftCardRepository->uploadInventory($id, $request->codes);

        return response()->json([
            'status'  => 'success',
            'message' => "Added {$result['added']} codes. Skipped {$result['skipped']} duplicate(s).",
            'added'   => $result['added'],
            'skipped' => $result['skipped'],
        ]);
    }

    /**
     * Toggle the active/inactive status of a gift card.
     *
     * PATCH /api/v1/admin/gift-cards/{id}/toggle-status
     */
    public function toggleStatus(string $id): JsonResponse
    {
        $card = $this->giftCardRepository->toggleStatus($id);

        return response()->json([
            'status'    => 'success',
            'message'   => 'Gift card status updated.',
            'is_active' => $card->is_active,
        ]);
    }

    /**
     * List gift card orders with filters.
     *
     * GET /api/v1/admin/gift-cards/orders
     *
     * Query params:
     * - agent_id (string, optional)
     * - status   (string, optional)
     * - from     (date, optional)
     * - to       (date, optional)
     * - per_page (int, optional)
     */
    public function orders(Request $request): JsonResponse
    {
        $filters = array_filter([
            'agent_id' => $request->query('agent_id'),
            'status'   => $request->query('status'),
            'from'     => $request->query('from'),
            'to'       => $request->query('to'),
        ], fn ($v) => $v !== null && $v !== '');

        $perPage = (int) $request->query('per_page', 25);

        $orders = $this->giftCardRepository->listOrders($filters, $perPage);

        return response()->json([
            'data' => GiftCardOrderResource::collection($orders)->items(),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page'    => $orders->lastPage(),
                'per_page'     => $orders->perPage(),
                'total'        => $orders->total(),
            ],
        ]);
    }
}
