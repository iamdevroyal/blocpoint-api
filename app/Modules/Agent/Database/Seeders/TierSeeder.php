<?php

namespace App\Modules\Agent\Database\Seeders;

use App\Modules\Agent\Models\Tier;
use Illuminate\Database\Seeder;

/**
 * TierSeeder — Seeds the BlocPoint tier structure into the core database.
 *
 * Tier 1: Basic (phone verification only) — low limits
 * Tier 2: Intermediate (BVN verified) — mid limits
 * Tier 3: Full KYC (BVN + ID document verified) — high limits
 *
 * All amounts are in Nigerian Naira (NGN).
 * Idempotent — uses updateOrCreate to avoid duplicate seeding.
 */
class TierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run(): void
    {
        $tiers = [
            [
                'name'             => 'Tier 1',
                'level'            => 1,
                // PRD: Tier 1 daily 250,000; single 50,000; cash-out 100,000
                'daily_limit'      => 300_000.00,
                'single_txn_limit' => 50_000.00,
                'cash_out_limit'   => 50_000.00,
            ],
            [
                'name'             => 'Tier 2',
                'level'            => 2,
                'daily_limit'      => 500_000.00,
                'single_txn_limit' => 100_000.00,
                'cash_out_limit'   => 100_000.00,
            ],
            [
                'name'             => 'Tier 3',
                'level'            => 3,
                // PRD: Tier 3 daily 50,000,000; single 1,000,000; cash-out 1,000,000
                'daily_limit'      => 50_000_000.00,
                'single_txn_limit' => 1_000_000.00,
                'cash_out_limit'   => 1_000_000.00,
            ],
        ];

        foreach ($tiers as $tier) {
            Tier::updateOrCreate(
                ['level' => $tier['level']],
                $tier
            );
        }

        $this->command->info('Tier seeder complete — Tier 1/2/3 seeded on core database.');
    }
}
