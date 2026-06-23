<?php

namespace App\Modules\Compliance\Services;

use App\Modules\Compliance\Models\AssetLot;
use App\Modules\Compliance\Models\AssetRealization;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * DigitalAssetGainService — Tracks stablecoin/crypto acquisitions and disposals.
 *
 * Uses FIFO (First-In, First-Out) matching to compute capital gains:
 *   gain = disposal proceeds − FIFO-matched acquisition cost
 *
 * Blocpoint tracks gains for reporting purposes but does NOT automatically
 * deduct tax from users (PRD §5.3).
 *
 * Supported events:
 *   - stablecoin_buy  → recordAcquisition()
 *   - stablecoin_sell → recordRealization()
 *   - stablecoin_swap → recordRealization() + recordAcquisition() for new asset
 */
class DigitalAssetGainService
{
    /**
     * Record a new asset acquisition (a "lot").
     *
     * Call this when an agent buys stablecoins or receives digital assets.
     *
     * @param  string  $agentId
     * @param  string  $asset      Ticker symbol, e.g. 'USDT', 'USDC'
     * @param  float   $quantity   Quantity of asset acquired
     * @param  float   $unitCost   NGN cost per unit at acquisition time
     * @param  string|null $acquiredAt ISO-8601 timestamp; defaults to now()
     * @return AssetLot
     */
    public function recordAcquisition(
        string  $agentId,
        string  $asset,
        float   $quantity,
        float   $unitCost,
        ?string $acquiredAt = null
    ): AssetLot {
        $lot = AssetLot::on('core')->create([
            'agent_id'           => $agentId,
            'asset'              => strtoupper($asset),
            'quantity'           => $quantity,
            'unit_cost'          => $unitCost,
            'remaining_quantity' => $quantity,
            'acquired_at'        => $acquiredAt ?? now()->toIso8601String(),
        ]);

        Log::info('DigitalAssetGainService: acquisition recorded', [
            'agent_id' => $agentId,
            'asset'    => $asset,
            'quantity' => $quantity,
            'lot_id'   => $lot->id,
        ]);

        return $lot;
    }

    /**
     * Record a disposal (sell/swap) and compute the FIFO capital gain.
     *
     * Walks through the agent's lots for this asset in FIFO order,
     * consuming them until the disposed quantity is fully accounted for.
     * Writes an AssetRealization row for each consumed lot.
     *
     * @param  string  $agentId
     * @param  string  $asset         Ticker symbol
     * @param  float   $quantity      Quantity disposed
     * @param  float   $proceeds      Total NGN proceeds from the disposal
     * @param  string  $transactionId UUID of the source transaction
     * @return array{gain: float, realizations: AssetRealization[]}
     *
     * @throws \RuntimeException if the agent has insufficient lot balance
     */
    public function recordRealization(
        string $agentId,
        string $asset,
        float  $quantity,
        float  $proceeds,
        string $transactionId
    ): array {
        $asset = strtoupper($asset);

        // Fetch FIFO-ordered lots with remaining balance
        $lots = AssetLot::on('core')
            ->where('agent_id', $agentId)
            ->where('asset', $asset)
            ->where('remaining_quantity', '>', 0)
            ->orderBy('acquired_at')
            ->orderBy('created_at')
            ->lockForUpdate()
            ->get();

        $totalAvailable = $lots->sum('remaining_quantity');

        if ($totalAvailable < $quantity) {
            throw new \RuntimeException(
                "Insufficient asset lot balance for {$asset}. Available: {$totalAvailable}, Requested: {$quantity}"
            );
        }

        $realizations = [];
        $totalCost    = 0.0;
        $remaining    = $quantity;

        return DB::connection('core')->transaction(function () use (
            $lots, $remaining, $quantity, $proceeds, $agentId, $asset, $transactionId, &$realizations, &$totalCost
        ) {
            foreach ($lots as $lot) {
                if ($remaining <= 0) {
                    break;
                }

                $consumed = min((float) $lot->remaining_quantity, $remaining);
                $lotCost  = round($consumed * (float) $lot->unit_cost, 4);

                // Reduce lot's remaining quantity
                $lot->remaining_quantity = round((float) $lot->remaining_quantity - $consumed, 8);
                $lot->save();

                // Proportional proceeds for this consumed slice
                $lotProceeds = round(($consumed / $quantity) * $proceeds, 4);
                $lotGain     = round($lotProceeds - $lotCost, 4);

                $realization = AssetRealization::on('core')->create([
                    'agent_id'       => $agentId,
                    'asset'          => $asset,
                    'quantity'       => $consumed,
                    'cost_basis'     => $lotCost,
                    'proceeds'       => $lotProceeds,
                    'gain'           => $lotGain,
                    'transaction_id' => $transactionId,
                ]);

                $realizations[] = $realization;
                $totalCost      += $lotCost;
                $remaining      -= $consumed;
            }

            $totalGain = round($proceeds - $totalCost, 4);

            Log::info('DigitalAssetGainService: realization recorded', [
                'agent_id'       => $agentId,
                'asset'          => $asset,
                'quantity'       => $quantity,
                'proceeds'       => $proceeds,
                'total_cost'     => $totalCost,
                'gain'           => $totalGain,
                'transaction_id' => $transactionId,
            ]);

            return [
                'gain'         => $totalGain,
                'realizations' => $realizations,
            ];
        });
    }

    /**
     * Get all asset lots for an agent and asset.
     *
     * @param  string  $agentId
     * @param  string  $asset
     * @return Collection
     */
    public function getLotsForAgent(string $agentId, string $asset): Collection
    {
        return AssetLot::on('core')
            ->where('agent_id', $agentId)
            ->where('asset', strtoupper($asset))
            ->orderBy('acquired_at')
            ->get();
    }

    /**
     * Summarize net gain/loss for an agent across all realizations in a period.
     *
     * @param  string    $agentId
     * @param  int       $year
     * @param  int|null  $month  If null, the full year is summarized
     * @return array{total_gain: float, total_loss: float, net_gain: float, by_asset: array}
     */
    public function summarizeGains(string $agentId, int $year, ?int $month = null): array
    {
        $query = AssetRealization::on('core')
            ->where('agent_id', $agentId)
            ->whereYear('created_at', $year);

        if ($month !== null) {
            $query->whereMonth('created_at', $month);
        }

        $rows = $query->get();

        $totalGain = 0.0;
        $totalLoss = 0.0;
        $byAsset   = [];

        foreach ($rows as $row) {
            $gain = (float) $row->gain;

            if ($gain >= 0) {
                $totalGain += $gain;
            } else {
                $totalLoss += abs($gain);
            }

            $byAsset[$row->asset]['total_gain']  = ($byAsset[$row->asset]['total_gain'] ?? 0) + max(0, $gain);
            $byAsset[$row->asset]['total_loss']  = ($byAsset[$row->asset]['total_loss'] ?? 0) + max(0, -$gain);
            $byAsset[$row->asset]['net_gain']    = ($byAsset[$row->asset]['net_gain'] ?? 0) + $gain;
        }

        return [
            'total_gain' => round($totalGain, 4),
            'total_loss' => round($totalLoss, 4),
            'net_gain'   => round($totalGain - $totalLoss, 4),
            'by_asset'   => $byAsset,
        ];
    }
}
