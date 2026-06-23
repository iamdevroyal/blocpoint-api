<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the bloc_lock_plans table on the core database.
 *
 * Each row is an individual time-locked savings commitment.
 * A user may have multiple active BlocLock plans simultaneously.
 * Each plan has its own dedicated savings_vault entry (vault_id).
 *
 * Status lifecycle:
 *   active → matured  (ProcessMaturityJob runs at 00:10 daily)
 *   active → broken   (user explicitly breaks early — forfeits interest)
 *   active → cancelled (admin action only)
 */
return new class extends Migration 
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('bloc_lock_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('vault_id');
            $table->string('plan_ref', 30)->unique(); // BLL-xxxxxx
            $table->decimal('amount', 15, 2); // principal locked
            $table->unsignedInteger('tenure_days'); // 30–365
            $table->timestampTz('start_at');
            $table->timestampTz('matures_at'); // indexed — queried by ProcessMaturityJob
            $table->decimal('interest_rate', 6, 4); // annual rate locked at creation
            $table->decimal('expected_interest', 15, 2);
            $table->json('penalty_rule')->nullable(); // e.g. {"type":"forfeit_interest"}
            $table->string('status', 20)->default('active'); // active | matured | broken | cancelled
            $table->timestampTz('broken_at')->nullable();
            // Populated on early break; null for matured / other statuses
            $table->decimal('penalty_amount', 15, 2)->nullable();
            $table->decimal('refund_amount', 15, 2)->nullable();
            $table->timestampsTz();

            $table->index('agent_id', 'idx_bloc_lock_agent');
            $table->index('matures_at', 'idx_bloc_lock_matures_at'); // critical for job query
            $table->index('status', 'idx_bloc_lock_status');

            $table->foreign('agent_id')
                ->references('id')
                ->on('agents')
                ->cascadeOnDelete();

            $table->foreign('vault_id')
                ->references('id')
                ->on('savings_vaults')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('bloc_lock_plans');
    }
};
