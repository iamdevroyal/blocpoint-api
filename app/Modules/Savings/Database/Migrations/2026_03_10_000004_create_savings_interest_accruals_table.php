<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the savings_interest_accruals table on the core database.
 *
 * Records daily interest snapshots per vault. The unique constraint on
 * (vault_id, accrual_date) makes the AccrueDailyInterestJob safely
 * idempotent — re-running never double-accrues.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('savings_interest_accruals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('vault_id');
            $table->string('product_code', 20);
            $table->date('accrual_date');
            $table->decimal('principal_basis', 15, 2);             // balance used for computation
            $table->decimal('rate_applied', 8, 6);                 // daily effective rate e.g. 0.000137
            $table->decimal('interest_amount', 15, 2);
            $table->string('status', 20)->default('pending');      // pending | credited | cancelled
            $table->uuid('credited_transaction_id')->nullable();   // FK to savings_transactions when credited
            $table->timestampsTz();

            // Idempotency guard — one accrual record per vault per day
            $table->unique(['vault_id', 'accrual_date'], 'uq_savings_accruals_vault_date');

            $table->index('agent_id',     'idx_savings_accruals_agent');
            $table->index('vault_id',     'idx_savings_accruals_vault');
            $table->index('product_code', 'idx_savings_accruals_product');
            $table->index('accrual_date', 'idx_savings_accruals_date');
            $table->index('status',       'idx_savings_accruals_status');

            $table->foreign('vault_id')
                ->references('id')
                ->on('savings_vaults')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('savings_interest_accruals');
    }
};
