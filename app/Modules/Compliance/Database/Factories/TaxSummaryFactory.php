<?php

namespace App\Modules\Compliance\Database\Factories;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Database\Eloquent\Factories\Factory;

class TaxSummaryFactory extends Factory
{
    protected $model = TaxSummary::class;

    public function definition(): array
    {
        $income = $this->faker->randomFloat(2, 5000, 200000);
        $tax    = round($income * 0.05, 4);

        return [
            'agent_id'       => Agent::factory(),
            'period_type'    => 'monthly',
            'period_month'   => now()->month,
            'period_quarter' => null,
            'period_year'    => now()->year,
            'total_income'   => $income,
            'total_tax'      => $tax,
            'income_by_type' => ['commission' => $income],
            'tax_by_type'    => ['commission' => $tax],
            'payment_status' => 'pending',
        ];
    }
}
