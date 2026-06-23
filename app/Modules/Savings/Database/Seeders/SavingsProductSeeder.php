<?php

namespace App\Modules\Savings\Database\Seeders;

use App\Modules\Savings\Models\SavingsProduct;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds the four BlocSave product configurations into savings_products.
 *
 * Rates are read from config/savings.php so they can be environment-specific.
 * Run: php artisan db:seed --class=SavingsProductSeeder
 */
class SavingsProductSeeder extends Seeder
{
    /**
     * Seed the savings products table.
     *
     * @return void
     */
    public function run(): void
    {
        $products = [
            [
                'id'                 => Str::uuid()->toString(),
                'code'               => 'blocflex',
                'name'               => 'BlocFlex',
                'currency'           => 'NGN',
                'interest_rate'      => config('savings.products.blocflex.annual_rate', 0.05),
                'interest_type'      => 'simple',
                'accrual_frequency'  => 'daily',
                'payout_frequency'   => config('savings.products.blocflex.payout_frequency', 'daily'),
                'min_amount'         => config('savings.min_fund_amount', 100),
                'max_amount'         => null,
                'lock_break_policy'  => null,
                'status'             => 'active',
            ],
            [
                'id'                 => Str::uuid()->toString(),
                'code'               => 'bloclock',
                'name'               => 'BlocLock',
                'currency'           => 'NGN',
                'interest_rate'      => config('savings.products.bloclock.annual_rate', 0.10),
                'interest_type'      => 'simple',
                'accrual_frequency'  => 'daily',
                'payout_frequency'   => config('savings.products.bloclock.payout_frequency', 'maturity'),
                'min_amount'         => config('savings.min_bloclock_amount', 1000),
                'max_amount'         => null,
                'lock_break_policy'  => ['type' => 'forfeit_interest'],
                'status'             => 'active',
            ],
            [
                'id'                 => Str::uuid()->toString(),
                'code'               => 'blocgoal',
                'name'               => 'BlocGoal',
                'currency'           => 'NGN',
                'interest_rate'      => config('savings.products.blocgoal.annual_rate', 0.12),
                'interest_type'      => 'simple',
                'accrual_frequency'  => 'daily',
                'payout_frequency'   => config('savings.products.blocgoal.payout_frequency', 'daily'),
                'min_amount'         => config('savings.min_fund_amount', 100),
                'max_amount'         => null,
                'lock_break_policy'  => null,
                'status'             => 'active',
            ],
            [
                'id'                 => Str::uuid()->toString(),
                'code'               => 'blocround',
                'name'               => 'BlocRound',
                'currency'           => 'NGN',
                'interest_rate'      => config('savings.products.blocround.annual_rate', 0.08),
                'interest_type'      => 'simple',
                'accrual_frequency'  => 'daily',
                'payout_frequency'   => config('savings.products.blocround.payout_frequency', 'daily'),
                'min_amount'         => 0,
                'max_amount'         => null,
                'lock_break_policy'  => null,
                'status'             => 'active',
            ],
        ];

        foreach ($products as $product) {
            SavingsProduct::on('core')->updateOrCreate(
                ['code' => $product['code']],
                $product
            );
        }

        $this->command->info('✅ Savings products seeded: BlocFlex (5%), BlocLock (10%), BlocGoal (12%), BlocRound (8%)');
    }
}
