<?php

namespace App\Modules\Transfer\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Transfer\Http\Requests\InternalTransferRequest;
use App\Modules\Transfer\Http\Requests\ResolveAccountRequest;
use App\Modules\Transfer\Http\Requests\ResolveInternalRequest;
use App\Modules\Transfer\Http\Requests\TransferRequest;
use App\Modules\Transfer\Http\Resources\TransferResource;
use App\Modules\Transfer\Repositories\TransferRepositoryInterface;
use App\Modules\Transfer\Services\TransferService;
use App\Modules\Wallet\Services\WalletService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles NIP external transfers and internal P2P transfers.
 */
class TransferController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected TransferService             $transferService,
        protected TransferRepositoryInterface $transferRepository,
        protected WalletService               $walletService
    ) {}

    /**
     * Resolve a bank account via NIP name enquiry.
     * POST /api/v1/transfers/resolve-account
     *
     * @param  ResolveAccountRequest $request
     * @return JsonResponse
     */
    public function resolveAccount(ResolveAccountRequest $request): JsonResponse
    {
        try {
            $result = $this->transferService->resolveAccount(
                $request->bank_code,
                $request->account_number
            );

            return $this->success($result);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Resolve an internal BlocPoint recipient by phone or email.
     * POST /api/v1/transfers/resolve-internal
     *
     * @param  ResolveInternalRequest $request
     * @return JsonResponse
     */
    public function resolveInternal(ResolveInternalRequest $request): JsonResponse
    {
        $result = $this->transferService->resolveInternalRecipient($request->identifier);

        if (!$result) {
            return $this->error('Recipient not found on BlocPoint.', 404);
        }

        return $this->success($result);
    }

    /**
     * Submit a new NIP (external) transfer.
     * POST /api/v1/transfers
     *
     * @param  TransferRequest $request
     * @return JsonResponse
     */
    public function store(TransferRequest $request): JsonResponse
    {
        try {
            $wallet = $this->walletService->getWallet($request->user()->id);

            $transfer = $this->transferService->initiateNipTransfer(
                $request->user()->id,
                $wallet->id,
                $request->validated()
            );

            return $this->created(new TransferResource($transfer));
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Submit an internal (P2P) transfer.
     * Supports two recipient modes:
     *  - wallet_tag (new):          wallet-to-wallet by tag (e.g. BLP-FX9K2-NGN)
     *  - recipient_wallet_id (legacy): phone/email-resolved wallet UUID
     *
     * POST /api/v1/transfers/internal
     *
     * @param  InternalTransferRequest $request
     * @return JsonResponse
     */
    public function storeInternal(InternalTransferRequest $request): JsonResponse
    {
        try {
            $transaction = $this->transferService->initiateInternal(
                senderAgentId:     $request->user()->id,
                sourceCurrency:    strtoupper($request->input('source_currency', 'NGN')),
                amount:            (float) $request->amount,
                narration:         $request->narration ?? 'Wallet transfer',
                recipientWalletId: $request->recipient_wallet_id,
                walletTag:         $request->wallet_tag,
            );

            return $this->created(['data' => $transaction->toArray()]);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    /**
     * Show a specific transfer by ID.
     * GET /api/v1/transfers/{id}
     *
     * @param  string  $id
     * @param  Request $request
     * @return JsonResponse
     */
    public function show(string $id, Request $request): JsonResponse
    {
        $transfer = $this->transferRepository->find($id);

        if (!$transfer || $transfer->transaction->agent_id !== $request->user()->id) {
            return $this->error('Transfer not found.', 404);
        }

        return $this->success(new TransferResource($transfer));
    }

    /**
     * Request a reversal for a completed transfer.
     * POST /api/v1/transfers/{id}/reverse
     *
     * @param  string  $id
     * @param  Request $request
     * @return JsonResponse
     */
    public function requestReversal(string $id, Request $request): JsonResponse
    {
        try {
            $transfer = $this->transferRepository->find($id);

            if (!$transfer || $transfer->transaction->agent_id !== $request->user()->id) {
                return $this->error('Transfer not found.', 404);
            }

            $this->transferService->requestReversal($transfer);

            return $this->success(['message' => 'Reversal request submitted.']);
        } catch (\Exception $e) {
            return $this->error($e->getMessage(), 422);
        }
    }
}
