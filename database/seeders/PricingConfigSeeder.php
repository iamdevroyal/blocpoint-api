<?php

namespace Database\Seeders;

use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\SystemConfig;
use Illuminate\Database\Seeder;

/**
 * PricingConfigSeeder — seeds all platform fee, rate, limit, tax,
 * and commission config keys into system_configs (admin DB).
 *
 * Run: php artisan db:seed --class=PricingConfigSeeder
 *
 * Keys are organised by group prefix (dot-notation):
 *   fee.*        — transaction fees charged to agents
 *   rate.*       — interest / yield rates for savings products
 *   tax.*        — compliance tax rates (Nigerian tax law defaults)
 *   limits.*     — product-level thresholds and limits
 *   stablecoin.* — crypto tier caps per agent tier
 *   commission.* — agent payout / revenue share rates
 *   virtualcard.*— virtual card product settings
 *
 * On conflict (key already exists), the row is SKIPPED so re-running
 * the seeder is safe and idempotent.
 */
class PricingConfigSeeder extends Seeder
{
    public function run(): void
    {
        // Use first super_admin as the actor; fall back to null updated_by if none found
        $actor = AdminUser::where('role', 'super_admin')->first();

        $configs = [
            // ── Transaction Fees ──────────────────────────────────────────────────────
            [
                'key'         => 'fee.bloclock.early_break_rate',
                'value'       => '0.02',
                'type'        => 'float',
                'description' => 'Early BlocLock break penalty as a fraction of principal (e.g. 0.02 = 2%)',
            ],
            [
                'key'         => 'fee.bloclock.min_break_penalty',
                'value'       => '100',
                'type'        => 'float',
                'description' => 'Minimum flat early-break penalty in ₦ regardless of principal size',
            ],
            [
                'key'         => 'fee.transfer.nip',
                'value'       => '10.75',
                'type'        => 'float',
                'description' => 'NIP (external bank) transfer flat fee in ₦',
            ],
            [
                'key'         => 'fee.transfer.p2p',
                'value'       => '0',
                'type'        => 'float',
                'description' => 'Internal P2P wallet-to-wallet flat fee in ₦ (currently free)',
            ],
            [
                'key'         => 'fee.withdrawal.flat',
                'value'       => '100',
                'type'        => 'float',
                'description' => 'Agent-assisted cash-out flat fee in ₦',
            ],
            [
                'key'         => 'fee.conversion.rate',
                'value'       => '0.005',
                'type'        => 'float',
                'description' => 'Fiat-to-fiat currency conversion platform fee as a fraction (0.005 = 0.5%)',
            ],
            [
                'key'         => 'fee.giftcard.platform_margin',
                'value'       => '0.05',
                'type'        => 'float',
                'description' => 'Platform markup on gift card face value (0.05 = 5%). Applied on top of provider cost',
            ],
            [
                'key'         => 'fee.virtualcard.creation',
                'value'       => '0',
                'type'        => 'float',
                'description' => 'One-time virtual card creation fee in ₦ (0 = free for MVP)',
            ],
            [
                'key'         => 'fee.virtualcard.maintenance_monthly',
                'value'       => '0',
                'type'        => 'float',
                'description' => 'Monthly virtual card maintenance fee in USD cents (0 = free for MVP)',
            ],

            // ── Interest / Yield Rates ────────────────────────────────────────────────
            [
                'key'         => 'rate.savings.blocflex',
                'value'       => '0.05',
                'type'        => 'float',
                'description' => 'BlocFlex annual interest rate (decimal, e.g. 0.05 = 5%)',
            ],
            [
                'key'         => 'rate.savings.bloclock',
                'value'       => '0.10',
                'type'        => 'float',
                'description' => 'BlocLock annual interest rate paid at maturity (decimal)',
            ],
            [
                'key'         => 'rate.savings.blocgoal',
                'value'       => '0.12',
                'type'        => 'float',
                'description' => 'BlocGoal annual interest rate accrued daily (decimal)',
            ],
            [
                'key'         => 'rate.savings.blocround',
                'value'       => '0.08',
                'type'        => 'float',
                'description' => 'BlocRound annual interest rate (decimal)',
            ],
            [
                'key'         => 'rate.lending.interest_rate',
                'value'       => '0.05',
                'type'        => 'float',
                'description' => 'Micro-loan flat interest rate per loan (decimal, e.g. 0.05 = 5%)',
            ],

            // ── Compliance / Tax Rates (Nigerian Tax Law) ─────────────────────────────
            [
                'key'         => 'tax.commission_rate',
                'value'       => '0.05',
                'type'        => 'float',
                'description' => 'Business Income Tax rate on agent commissions (5% per CITA)',
            ],
            [
                'key'         => 'tax.gift_card_margin_rate',
                'value'       => '0.05',
                'type'        => 'float',
                'description' => 'Business Income Tax rate on gift card margin income (5%)',
            ],
            [
                'key'         => 'tax.stablecoin_profit_rate',
                'value'       => '0.10',
                'type'        => 'float',
                'description' => 'Capital Gains Tax rate on stablecoin/crypto profit (10% per CGT Act)',
            ],
            [
                'key'         => 'tax.other_income_rate',
                'value'       => '0',
                'type'        => 'float',
                'description' => 'Tax rate on unclassified income types (0% default)',
            ],

            // ── Product Limits ────────────────────────────────────────────────────────
            [
                'key'         => 'lending.min_amount',
                'value'       => '10000',
                'type'        => 'float',
                'description' => 'Minimum micro-loan principal in ₦',
            ],
            [
                'key'         => 'lending.min_tenure_days',
                'value'       => '7',
                'type'        => 'integer',
                'description' => 'Minimum loan tenure in days',
            ],
            [
                'key'         => 'lending.max_tenure_days',
                'value'       => '90',
                'type'        => 'integer',
                'description' => 'Maximum loan tenure in days',
            ],

            // ── BlocLock Product Limits ───────────────────────────────────────────────
            [
                'key'         => 'savings.bloclock.min_amount',
                'value'       => '1000',
                'type'        => 'float',
                'description' => 'Minimum amount for creating a BlocLock plan in ₦',
            ],
            [
                'key'         => 'savings.bloclock.min_tenure_days',
                'value'       => '30',
                'type'        => 'integer',
                'description' => 'Minimum tenure duration for a BlocLock plan (days)',
            ],
            [
                'key'         => 'savings.bloclock.max_tenure_days',
                'value'       => '365',
                'type'        => 'integer',
                'description' => 'Maximum tenure duration for a BlocLock plan (days)',
            ],

            // ── BlocRound Caps ────────────────────────────────────────────────────────
            [
                'key'         => 'savings.blocround.daily_cap',
                'value'       => '5000',
                'type'        => 'float',
                'description' => 'Max total BlocRound savings per agent per day in ₦',
            ],
            [
                'key'         => 'savings.blocround.monthly_cap',
                'value'       => '50000',
                'type'        => 'float',
                'description' => 'Max total BlocRound savings per agent per month in ₦',
            ],

            // ── Stablecoin Tier Limits ────────────────────────────────────────────────
            [
                'key'         => 'stablecoin.tier1.buy_limit',
                'value'       => '10000',
                'type'        => 'float',
                'description' => 'Tier 1 max per-order stablecoin buy amount in ₦',
            ],
            [
                'key'         => 'stablecoin.tier1.daily_buy_cap',
                'value'       => '20000',
                'type'        => 'float',
                'description' => 'Tier 1 daily stablecoin buy cap in ₦',
            ],
            [
                'key'         => 'stablecoin.tier1.sell_limit',
                'value'       => '0',
                'type'        => 'float',
                'description' => 'Tier 1 stablecoin sell limit in ₦ (0 = selling disabled)',
            ],
            [
                'key'         => 'stablecoin.tier2.buy_limit',
                'value'       => '100000',
                'type'        => 'float',
                'description' => 'Tier 2 max per-order stablecoin buy amount in ₦',
            ],
            [
                'key'         => 'stablecoin.tier2.daily_buy_cap',
                'value'       => '500000',
                'type'        => 'float',
                'description' => 'Tier 2 daily stablecoin buy cap in ₦',
            ],
            [
                'key'         => 'stablecoin.tier2.sell_limit',
                'value'       => '50000',
                'type'        => 'float',
                'description' => 'Tier 2 stablecoin sell limit per order in ₦',
            ],
            [
                'key'         => 'stablecoin.tier3.buy_limit',
                'value'       => '1000000',
                'type'        => 'float',
                'description' => 'Tier 3 max per-order stablecoin buy amount in ₦',
            ],
            [
                'key'         => 'stablecoin.tier3.daily_buy_cap',
                'value'       => '5000000',
                'type'        => 'float',
                'description' => 'Tier 3 daily stablecoin buy cap in ₦',
            ],
            [
                'key'         => 'stablecoin.tier3.sell_limit',
                'value'       => '1000000',
                'type'        => 'float',
                'description' => 'Tier 3 stablecoin sell limit per order in ₦',
            ],

            // ── Virtual Card Settings ─────────────────────────────────────────────────
            [
                'key'         => 'virtualcard.min_funding.5000_limit',
                'value'       => '300',
                'type'        => 'integer',
                'description' => 'Minimum initial funding for $5,000-limit card in USD cents (300 = $3.00)',
            ],
            [
                'key'         => 'virtualcard.min_funding.10000_limit',
                'value'       => '400',
                'type'        => 'integer',
                'description' => 'Minimum initial funding for $10,000-limit card in USD cents (400 = $4.00)',
            ],
            [
                'key'         => 'virtualcard.fx_rate_fallback',
                'value'       => '154000',
                'type'        => 'integer',
                'description' => 'Fallback NGN/USD rate in kobo used when provider is unavailable (154000 = ₦1,540/$1)',
            ],

            // ── Agent Commissions ──────────────────────────────────────────────────────
            [
                'key'         => 'commission.tier1.deposit',
                'value'       => '50',
                'type'        => 'float',
                'description' => 'Flat commission paid to Tier 1 agent per successful deposit transaction (₦)',
            ],
            [
                'key'         => 'commission.tier2.withdrawal',
                'value'       => '0.002',
                'type'        => 'float',
                'description' => 'Tier 2 agent withdrawal commission as fraction of transaction amount (0.002 = 0.2%)',
            ],
            [
                'key'         => 'commission.super_agent.network_share',
                'value'       => '0.15',
                'type'        => 'float',
                'description' => 'Super agent share of platform network fee revenue (0.15 = 15%), settled monthly',
            ],
        ];

        foreach ($configs as $config) {
            // Skip if key already exists — idempotent re-run safety
            if (SystemConfig::where('key', $config['key'])->exists()) {
                $this->command->line("  Skipping existing key: {$config['key']}");
                continue;
            }

            SystemConfig::create([
                'key'          => $config['key'],
                'value'        => $config['value'],
                'type'         => $config['type'],
                'description'  => $config['description'],
                'is_encrypted' => false,
                'updated_by'   => $actor?->id,
            ]);

            $this->command->info("  Seeded: {$config['key']} = {$config['value']}");
        }

        $this->command->info('PricingConfigSeeder completed. ' . count($configs) . ' keys processed.');
    }
}
