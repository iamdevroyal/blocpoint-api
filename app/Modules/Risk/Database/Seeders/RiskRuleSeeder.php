<?php

namespace App\Modules\Risk\Database\Seeders;

use App\Modules\Risk\Models\RiskRule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seed default RiskRule records for common fraud scenarios across channels.
 *
 * Channels covered:
 *  - transfers       → high-amount, high-velocity cash-out
 *  - gift_card       → gift-card abuse (velocity and high-value)
 *  - stablecoin      → on/off-ramp abuse and layering
 *
 * These rules are intentionally conservative and can be tuned per environment.
 */
class RiskRuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run(): void
    {
        // Ensure we are writing to the core connection
        DB::connection('core');

        $this->seedTransferRules();
        $this->seedGiftCardRules();
        $this->seedStablecoinRules();
    }

    /**
     * Seed rules for NIP / internal transfers.
     *
     * Focus: unusually large single transfers and short-term velocity spikes.
     *
     * @return void
     */
    protected function seedTransferRules(): void
    {
        RiskRule::updateOrCreate(
            ['name' => 'High Value Transfer'],
            [
                'description' => 'Flag very large single transfers for review.',
                'criteria'    => [
                    'type'       => 'transfer',
                    'max_amount' => 5_000_000.00, // ₦5,000,000+ (amount is in Naira units as per project convention)
                ],
                'weight'      => 40,
                'is_active'   => true,
            ]
        );

        RiskRule::updateOrCreate(
            ['name' => 'Transfer Velocity Spike'],
            [
                'description' => 'Flag agents who perform too many transfers in a short window.',
                'criteria'    => [
                    'type'                    => 'transfer',
                    'velocity_window_minutes' => 30,
                    'velocity_max_txn_count'  => 30,
                ],
                'weight'      => 30,
                'is_active'   => true,
            ]
        );
    }

    /**
     * Seed rules for digital gift-card purchases.
     *
     * Focus: high-value orders and hour-level velocity caps.
     *
     * @return void
     */
    protected function seedGiftCardRules(): void
    {
        RiskRule::updateOrCreate(
            ['name' => 'High Value GiftCard Purchase'],
            [
                'description' => 'Flag individual gift-card orders above the typical range.',
                'criteria'    => [
                    'type'       => 'gift_card',
                    'max_amount' => 500_000.00, // ₦500k+ per order
                ],
                'weight'      => 40,
                'is_active'   => true,
            ]
        );

        RiskRule::updateOrCreate(
            ['name' => 'GiftCard Hourly Velocity'],
            [
                'description' => 'Limit total gift-card spend in a rolling 1-hour window.',
                'criteria'    => [
                    'type'                      => 'gift_card',
                    'velocity_window_minutes'   => 60,
                    'velocity_max_total_amount' => 5_000_000.00, // ₦1m in 60 minutes
                ],
                'weight'      => 40,
                'is_active'   => true,
            ]
        );
    }

    /**
     * Seed rules for stablecoin buy/sell operations.
     *
     * Focus: large buys/sells that may indicate layering or rapid cash-out.
     *
     * @return void
     */
    protected function seedStablecoinRules(): void
    {
        RiskRule::updateOrCreate(
            ['name' => 'High Value Stablecoin Buy'],
            [
                'description' => 'Flag unusually large stablecoin buys for review.',
                'criteria'    => [
                    'type'       => 'stablecoin_buy',
                    'max_amount' => 10_000_000.00, // ₦5m+ per buy
                ],
                'weight'      => 40,
                'is_active'   => true,
            ]
        );

        RiskRule::updateOrCreate(
            ['name' => 'High Value Stablecoin Sell'],
            [
                'description' => 'Flag unusually large stablecoin cash-outs.',
                'criteria'    => [
                    'type'       => 'stablecoin_sell',
                    'max_amount' => 5_000_000.00, // ₦5m+ per sell
                ],
                'weight'      => 40,
                'is_active'   => true,
            ]
        );

        RiskRule::updateOrCreate(
            ['name' => 'Stablecoin Velocity'],
            [
                'description' => 'Limit total stablecoin volume in a 24-hour window.',
                'criteria'    => [
                    'type'                      => 'stablecoin',
                    'velocity_window_minutes'   => 24 * 60,
                    'velocity_max_total_amount' => 50_000_000.00, // ₦20m per day
                ],
                'weight'      => 30,
                'is_active'   => true,
            ]
        );
    }
}


