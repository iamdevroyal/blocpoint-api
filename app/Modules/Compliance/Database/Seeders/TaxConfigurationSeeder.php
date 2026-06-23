<?php

namespace App\Modules\Compliance\Database\Seeders;

use App\Modules\Compliance\Models\TaxConfiguration;
use Illuminate\Database\Seeder;

/**
 * TaxConfigurationSeeder — Seeds a default TaxConfiguration for development.
 *
 * In production, TaxConfiguration records are created lazily by
 * TaxComplianceService::getConfiguration() when an agent first accesses
 * the compliance dashboard.
 */
class TaxConfigurationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run(): void
    {
        $this->command->info('Seeding default TaxConfiguration for development...');

        // This seeder is intentionally lightweight.
        // In production, configurations are created on demand.
        // Add agent-specific seeds here for local development as needed.

        $this->command->info('TaxConfiguration seeder complete (no records needed — lazy creation is used).');
    }
}
