<?php

namespace App\Modules\Savings\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * SavingsOverviewResource — aggregate summary across all products.
 */
class SavingsOverviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'total_balance'         => $this->resource['total_balance'] ?? 0,
            'total_locked'          => $this->resource['total_locked'] ?? 0,
            'total_interest_earned' => $this->resource['total_interest_earned'] ?? 0,
            'total_accrued'         => $this->resource['total_accrued'] ?? 0,
            'vault_count'           => $this->resource['vault_count'] ?? 0,
            'breakdown'             => $this->resource['breakdown'] ?? [],
        ];
    }
}
