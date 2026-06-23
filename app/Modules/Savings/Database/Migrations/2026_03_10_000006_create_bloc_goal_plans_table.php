<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the bloc_goal_plans table on the core database.
 *
 * Each row is a named savings goal. Users can have multiple active goals.
 * Each goal has its own dedicated savings_vault entry (vault_id).
 *
 * auto_save_rule JSON shape:
 *   {
 *     "frequency": "weekly",   // daily | weekly | monthly
 *     "amount": 50000,
 *     "day_of_week": 1         // 1=Monday (for weekly), or day_of_month (for monthly)
 *   }
 *
 * Status lifecycle:
 *   active → achieved  (when saved_amount >= target_amount)
 *   active → paused    (user pauses contributions)
 *   active → cancelled (user cancels goal)
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('bloc_goal_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('vault_id');
            $table->string('goal_ref', 30)->unique();              // BLG-xxxxxx
            $table->string('goal_name', 100);
            $table->decimal('target_amount', 15, 2);
            $table->decimal('saved_amount', 15, 2)->default(0);
            $table->date('target_date')->nullable();
            $table->boolean('auto_save_enabled')->default(false);
            $table->json('auto_save_rule')->nullable();             // see migration doc above
            $table->string('status', 20)->default('active');       // active | achieved | paused | cancelled
            $table->timestampsTz();

            $table->index('agent_id', 'idx_bloc_goal_agent');
            $table->index('status',   'idx_bloc_goal_status');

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
        Schema::connection('core')->dropIfExists('bloc_goal_plans');
    }
};
