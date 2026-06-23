<?php

namespace Database\Seeders;

use App\Modules\Wallet\Models\Currency;
use Illuminate\Database\Seeder;

/**
 * Seeds supported currencies into the currencies reference table.
 */
class CurrencySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $currencies = [
            ['currency_code' => 'NGN',  'name' => 'Nigerian Naira',  'symbol' => '₦', 'decimals' => 2, 'is_active' => true],
            // ['currency_code' => 'KES',  'name' => 'Kenya Shilling',  'symbol' => 'k', 'decimals' => 2, 'is_active' => true],
            // ['currency_code' => 'GHC',  'name' => 'Ghana Cedes',  'symbol' => 'C', 'decimals' => 2, 'is_active' => true],
            // ['currency_code' => 'USDT', 'name' => 'Tether', 'symbol' => '$', 'decimals' => 6, 'is_active' => true],
            ['currency_code' => 'USD', 'name' => 'USD Dollar', 'symbol' => '$', 'decimals' => 2, 'is_active' => true],
        ];

        foreach ($currencies as $currency) {
            Currency::on('core')->updateOrCreate(
                ['currency_code' => $currency['currency_code']],
                $currency
            );
        }
    }
}
