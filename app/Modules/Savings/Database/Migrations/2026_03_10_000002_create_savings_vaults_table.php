<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Creates the savings_vaults table on the core database.
 *
 * A savings vault is the balance-holding entity for each user per product.
 * BlocFlex and BlocRound each get one vault per agent (unique constraint).
 * BlocLock and BlocGoal create one vault per plan.
 */
return new class extends Migration 
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('savings_vaults', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->string('product_code', 20);
            $table->string('vault_ref', 30)->unique(); // BLF-xxxxxx | BLL-xxxxxx | BLG-xxxxxx | BLR-xxxxxx
            $table->string('currency', 10)->default('NGN');
            $table->decimal('available_balance', 15, 2)->default(0);
            $table->decimal('locked_balance', 15, 2)->default(0); // used by BlocLock plans
            $table->decimal('accrued_interest', 15, 2)->default(0);
            $table->decimal('paid_interest', 15, 2)->default(0);
            $table->string('status', 20)->default('active'); // active | frozen | closed
            $table->json('metadata')->nullable();
            $table->timestampsTz();

            $table->index('agent_id', 'idx_savings_vaults_agent');
            $table->index('product_code', 'idx_savings_vaults_product');
            $table->index('status', 'idx_savings_vaults_status');
            $table->index(['agent_id', 'product_code'], 'idx_savings_vaults_agent_product');

            $table->foreign('agent_id')
                ->references('id')
                ->on('agents')
                ->cascadeOnDelete();

            $table->foreign('product_code')
                ->references('code')
                ->on('savings_products')
                ->restrictOnDelete();
        });

        // Partial unique index: BlocFlex and BlocRound must have exactly ONE vault per agent.
        // BlocLock and BlocGoal are excluded — they create one vault per plan.
        DB::connection('core')->statement(
            "CREATE UNIQUE INDEX uq_savings_vaults_agent_blocflex_blocround
             ON savings_vaults(agent_id, product_code)
             WHERE product_code IN ('blocflex', 'blocround')"
        );
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('savings_vaults');
    }
};
