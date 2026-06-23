<?php

namespace App\Modules\Conversion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Conversion\Http\Requests\ConversionQuoteRequest;
use App\Modules\Conversion\Http\Requests\ExecuteConversionRequest;
use App\Modules\Conversion\Http\Resources\ConversionResource;
use App\Modules\Conversion\Services\ConversionService;
use App\Modules\Stablecoin\Services\StablecoinService;
use App\Modules\Wallet\Exceptions\InsufficientBalanceException;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Handles currency conversion operations for authenticated agents.
 *
 * NGN → USD is a special case: it does NOT execute a wallet-to-wallet swap.
 * Instead it submits a Yellow Card Collection and returns bank transfer details.
 * The user manually pays into the YC virtual account; the webhook credits USD.
 */
class ConversionController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected ConversionService $conversionService,
        protected StablecoinService $stablecoinService,
    ) {}

    /**
     * Get a live conversion quote.
     *
     * For NGN→USD: returns a live YC-sourced rate (not the internal FX table).
     * For all other pairs: uses the internal ExchangeRateService.
     *
     * GET /api/v1/conversions/quote?from=NGN&to=USD&amount=5000
     *
     * @param  ConversionQuoteRequest $request
     * @return JsonResponse
     */
    public function quote(ConversionQuoteRequest $request): JsonResponse
    {
        $from   = strtoupper($request->validated('from'));
        $to     = strtoupper($request->validated('to'));
        $amount = (float) $request->validated('amount');

        // NGN→USD: fetch rate from Yellow Card
        if ($from === 'NGN' && $to === 'USD') {
            try {
                $ratesResponse = $this->stablecoinService->getYcNgnUsdRate();
                return $this->success([
                    'from_currency' => 'NGN',
                    'to_currency'   => 'USD',
                    'from_amount'   => $amount,
                    'rate'          => $ratesResponse['rate'],
                    'to_amount'     => round($amount / max($ratesResponse['rate'], 1), 6),
                    'fee'           => 0,
                    'total_debit'   => $amount,
                    'flow'          => 'yc_collection', // signals frontend to show bank transfer UI
                ]);
            } catch (\Exception $e) {
                return $this->error($e->getMessage(), 422);
            }
        }

        // All other pairs: standard internal FX
        $quote = $this->conversionService->getQuote($from, $to, $amount);
        return $this->success($quote);
    }

    /**
     * Execute a wallet-to-wallet currency conversion, or initiate YC Collection for NGN→USD.
     * Validates the agent's PIN before proceeding.
     *
     * POST /api/v1/conversions
     *
     * @param  ExecuteConversionRequest $request
     * @return JsonResponse
     */
    public function store(ExecuteConversionRequest $request): JsonResponse
    {
        $agent = $request->user();
        $data  = $request->validated();

        $from = strtoupper($data['from_currency']);
        $to   = strtoupper($data['to_currency']);

        // Verify PIN before touching wallets
        if (!Hash::check($data['pin'], $agent->pin_hash)) {
            return $this->error('Incorrect PIN. Please try again.', 422);
        }

        // ── NGN → USD: YC Collection flow ──────────────────────────────────
        if ($from === 'NGN' && $to === 'USD') {
            try {
                $result = $this->stablecoinService->fundUsdWallet($agent, [
                    'ngn_amount' => (float) $data['amount'],
                ]);
                return $this->created($result);
            } catch (\Exception $e) {
                return $this->error($e->getMessage(), 422);
            }
        }

        // ── All other pairs: standard wallet swap ───────────────────────────
        try {
            $conversion = $this->conversionService->convert(
                agentId:        $agent->id,
                fromCurrency:   $from,
                toCurrency:     $to,
                fromAmount:     (float) $data['amount'],
                idempotencyKey: $data['idempotency_key'] ?? null,
            );
        } catch (InsufficientBalanceException $e) {
            return $this->error('Insufficient balance for this conversion.', 422);
        } catch (\RuntimeException $e) {
            return $this->error($e->getMessage(), 422);
        }

        return $this->created(new ConversionResource($conversion));
    }

    /**
     * List the agent's conversion history.
     * GET /api/v1/conversions
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $conversions = \App\Modules\Conversion\Models\ConversionTransaction::on('core')
            ->where('agent_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(15);

        return $this->success(ConversionResource::collection($conversions)->response()->getData(true));
    }
}

