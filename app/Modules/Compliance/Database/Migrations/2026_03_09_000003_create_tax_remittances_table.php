<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the tax_remittances table.
 *
 * Represents a batch remittance of collected tax for a period and tax type.
 * Admin staff create these batches, then submit them to FIRS, at which point
 * the corresponding tax_events are updated to 'remitted'.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('tax_remittances', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->string('tax_type', 30)->comment('vat | emtl | digital_gain');
            $table->date('period_start');
            $table->date('period_end');

            $table->decimal('total_amount', 19, 4)->default(0);
            $table->string('status', 20)->default('pending')
                ->comment('pending | submitted | remitted');

            $table->string('firs_reference', 100)->nullable();
            $table->timestampTz('submitted_at')->nullable();

            $table->timestampsTz();

            $table->index('tax_type', 'tax_remittances_type_idx');
            $table->index('status', 'tax_remittances_status_idx');
            $table->index(['period_start', 'period_end'], 'tax_remittances_period_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('tax_remittances');
    }
};
