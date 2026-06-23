<?php

namespace App\Modules\Compliance\Database\Factories;

use App\Modules\Agent\Models\Agent;
use App\Modules\Compliance\Models\FIRSSubmission;
use App\Modules\Compliance\Models\TaxSummary;
use Illuminate\Database\Eloquent\Factories\Factory;

class FIRSSubmissionFactory extends Factory
{
    protected $model = FIRSSubmission::class;

    public function definition(): array
    {
        $agent   = Agent::factory()->create();
        $summary = TaxSummary::factory()->create(['agent_id' => $agent->id]);

        return [
            'agent_id'        => $agent->id,
            'tax_summary_id'  => $summary->id,
            'tin'             => 'TIN' . $this->faker->numerify('##########'),
            'period_month'    => now()->month,
            'period_year'     => now()->year,
            'income_amount'   => $summary->total_income,
            'tax_amount'      => $summary->total_tax,
            'firs_reference'  => 'FIRS-SANDBOX-' . strtoupper($this->faker->lexify('????????')),
            'status'          => 'submitted',
            'request_payload' => null,
            'response_payload' => null,
            'submitted_at'    => now(),
            'confirmed_at'    => null,
        ];
    }
}
