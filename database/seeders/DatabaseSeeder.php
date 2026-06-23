<?php

namespace Database\Seeders;

use App\Modules\Agent\Database\Seeders\TierSeeder;
use App\Modules\Admin\Database\Seeders\AdminSeeder;
use App\Modules\Admin\Database\Seeders\SuperAdminSeeder;
use App\Modules\Compliance\Database\Seeders\TaxConfigurationSeeder;
use App\Modules\Risk\Database\Seeders\RiskRuleSeeder;
use App\Modules\Savings\Database\Seeders\SavingsProductSeeder;
use App\Modules\Agent\Models\Agent;
use App\Modules\Agent\Models\Tier;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Modules\Stablecoin\Database\Seeders\CountrySeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Core reference data
        $this->call([
            CurrencySeeder::class,
            CountrySeeder::class,
            AccountSeeder::class,
            TierSeeder::class,
            SavingsProductSeeder::class, // Added to fix vault creation constraints
            PricingConfigSeeder::class,  // Added to initialize all fee/rate/limits
            TaxConfigurationSeeder::class,
            RiskRuleSeeder::class,
            AdminSeeder::class,
            SuperAdminSeeder::class,
        ]);



        // Optional: create a sample Agent for local/staging smoke tests
        if (!Agent::on('core')->where('phone', '08000000000')->exists()) {
            $tier = Tier::on('core')->orderBy('level')->first();

            $agent = Agent::on('core')->create([
                'phone'    => '08000000000',
                'tier_id'  => $tier?->id,
                'pin_hash' => Hash::make('1234'),
                'status'   => 'active',
            ]);
        }
    }
}
