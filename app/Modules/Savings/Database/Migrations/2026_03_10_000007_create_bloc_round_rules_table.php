<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the bloc_round_rules table on the core database.
 *
 * Stores the BlocRound configuration per agent (one row per agent).
 * Each trigger type has its own boolean column so users can toggle
 * individual triggers independently without multiple rule rows.
 *
 * Rounding modes:
 *   nearest_100  — round up spend to the next ₦100 and save the difference
 *   nearest_500  — round up spend to the next ₦500 and save the difference
 *   fixed_amount — save a fixed amount on every eligible transaction
 *   percentage   — save X% of the transaction amount
 *
 * Trigger types (individual boolean columns):
 *   transfer_out_enabled  — save on outgoing transfers (default true)
 *   bill_payment_enabled  — save on bill payments (airtime/data/cable)
 *   card_spend_enabled    — save on virtual/physical card spend
 *   inflow_enabled        — save when receiving funds into wallet
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('bloc_round_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->unique();                    // one rule record per agent
            $table->string('rule_ref', 30)->unique();              // BLR-xxxxxx
            $table->boolean('is_enabled')->default(false);

            // Individual trigger toggle columns
            $table->boolean('transfer_out_enabled')->default(true);   // default ON (per spec)
            $table->boolean('bill_payment_enabled')->default(false);
            $table->boolean('card_spend_enabled')->default(false);
            $table->boolean('inflow_enabled')->default(false);

            $table->string('rounding_mode', 20);                  // nearest_100 | nearest_500 | fixed_amount | percentage
            $table->decimal('rounding_value', 15, 2)->default(0); // e.g. 100 for nearest_100, or 2.5 for 2.5%
            $table->string('destination_product_code', 20)->default('blocflex');
            $table->decimal('daily_cap', 15, 2)->nullable();
            $table->decimal('monthly_cap', 15, 2)->nullable();
            $table->timestampsTz();

            $table->index('agent_id',    'idx_bloc_round_agent');
            $table->index('is_enabled',  'idx_bloc_round_enabled');

            $table->foreign('agent_id')
                ->references('id')
                ->on('agents')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('bloc_round_rules');
    }
};
