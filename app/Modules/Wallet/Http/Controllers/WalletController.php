<?php

namespace App\Modules\Wallet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Wallet\Http\Requests\CreateWalletRequest;
use App\Modules\Wallet\Http\Resources\WalletResource;
use App\Modules\Wallet\Repositories\WalletRepositoryInterface;
use App\Modules\Wallet\Services\WalletService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Handles wallet operations for authenticated agents.
 */
class WalletController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected WalletService             $walletService,
        protected WalletRepositoryInterface $walletRepository
    ) {}

    /**
     * List all wallets for the authenticated agent.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $wallets = $this->walletService->getAllWallets($request->user()->id);

        return $this->success(WalletResource::collection($wallets));
    }

    /**
     * Create a new wallet for the authenticated agent.
     * The currency must be active and the agent must not already have a wallet in it.
     *
     * POST /api/v1/wallets
     *
     * @param  CreateWalletRequest $request
     * @return JsonResponse
     */
    public function store(CreateWalletRequest $request): JsonResponse
    {
        $wallet = $this->walletService->getOrCreateWallet(
            $request->user()->id,
            strtoupper($request->currency)
        );

        return $this->created(new WalletResource($wallet));
    }

    /**
     * Return currencies available for the agent to open a new wallet in.
     * Only active currencies the agent does NOT already have a wallet for are returned.
     *
     * GET /api/v1/wallets/available-currencies
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function availableCurrencies(Request $request): JsonResponse
    {
        $currencies = $this->walletService->getAvailableCurrencies($request->user()->id);

        return $this->success($currencies);
    }

    /**
     * Resolve a wallet by its wallet_tag.
     * Returns the recipient's name and currency — used by the P2P Send flow.
     *
     * GET /api/v1/wallets/resolve?tag={wallet_tag}
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function resolveByTag(Request $request): JsonResponse
    {
        $tag = $request->query('tag');

        if (!$tag) {
            return $this->error('The tag parameter is required.', 422);
        }

        $wallet = $this->walletRepository->findByTag($tag);

        if (!$wallet) {
            return $this->error('Wallet tag not found.', 404);
        }

        $wallet->loadMissing('agent.profile');

        return $this->success([
            'wallet_tag' => $wallet->wallet_tag,
            'currency'   => $wallet->currency,
            'agent_name' => trim(($wallet->agent->profile->first_name ?? '') . ' ' . ($wallet->agent->profile->last_name ?? '')) ?: 'BlocPoint User',
        ]);
    }

    /**
     * Get a specific wallet by currency.
     *
     * @param  Request $request
     * @param  string  $currency
     * @return JsonResponse
     */
    public function show(Request $request, string $currency = 'NGN'): JsonResponse
    {
        $wallet = $this->walletService->getWallet($request->user()->id, strtoupper($currency));

        return $this->success(new WalletResource($wallet));
    }

    /**
     * Get the balance breakdown for a specific wallet.
     *
     * @param  Request $request
     * @param  string  $currency
     * @return JsonResponse
     */
    public function balance(Request $request, string $currency = 'NGN'): JsonResponse
    {
        $wallet  = $this->walletService->getWallet($request->user()->id, strtoupper($currency));
        $balance = $this->walletService->getBalance($wallet->id);

        return $this->success($balance);
    }

    /**
     * Get active holds on a wallet.
     *
     * @param  Request $request
     * @param  string  $currency
     * @return JsonResponse
     */
    public function holds(Request $request, string $currency = 'NGN'): JsonResponse
    {
        $wallet = $this->walletService->getWallet($request->user()->id, strtoupper($currency));
        $holds  = $this->walletService->getHolds($wallet->id);

        return $this->success($holds);
    }
}
