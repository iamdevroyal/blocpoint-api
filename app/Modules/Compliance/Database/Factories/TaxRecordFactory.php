<?php

namespace App\Modules\Compliance\Database\Factories;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Models\TaxRecord;
use Illuminate\Database\Eloquent\Factories\Factory;

class TaxRecordFactory extends Factory
{
    protected $model = TaxRecord::class;

    public function definition(): array
    {
        $incomeType  = $this->faker->randomElement(['commission', 'gift_card_margin', 'stablecoin_profit']);
        $amount      = $this->faker->randomFloat(2, 1000, 50000);
        $rates       = ['commission' => 5.00, 'gift_card_margin' => 5.00, 'stablecoin_profit' => 10.00];
        $rate        = $rates[$incomeType];
        $taxAmount   = round($amount * ($rate / 100), 4);

        return [
            'agent_id'       => Agent::factory(),
            'transaction_id' => $this->faker->uuid(),
            'income_type'    => $incomeType,
            'income_amount'  => $amount,
            'tax_rate'       => $rate,
            'tax_amount'     => $taxAmount,
            'period_month'   => now()->month,
            'period_year'    => now()->year,
        ];
    }
}
