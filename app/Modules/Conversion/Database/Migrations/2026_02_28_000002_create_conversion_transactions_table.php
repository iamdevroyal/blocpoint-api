<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the conversion_transactions table.
 *
 * Stores every fiat-to-fiat wallet conversion:
 *  - which agent performed it
 *  - from/to currencies and amounts
 *  - the locked exchange rate and fee at time of execution
 *  - unique reference for display and idempotency_key for replay protection
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('conversion_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');

            $table->string('from_currency', 10);
            $table->string('to_currency', 10);

            $table->decimal('from_amount', 19, 4);   // amount debited from source wallet
            $table->decimal('to_amount', 19, 4);     // amount credited to target wallet
            $table->decimal('exchange_rate', 19, 8); // locked rate at time of conversion

            $table->decimal('fee_amount', 19, 4)->default(0);
            $table->string('fee_currency', 10)->default('NGN');

            $table->string('status', 20)->default('completed'); // completed | failed

            // Unique reference for display (e.g. BPC-XXXXXX)
            $table->string('reference', 50)->unique();

            // Client-supplied UUID for replay protection — second call with same key returns original
            $table->string('idempotency_key', 64)->nullable()->unique();

            $table->timestampsTz();

            // Indexes
            $table->index('agent_id',       'idx_conversions_agent');
            $table->index('from_currency',  'idx_conversions_from');
            $table->index('to_currency',    'idx_conversions_to');
            $table->index('status',         'idx_conversions_status');

            // Foreign key to agents
            $table->foreign('agent_id')
                ->references('id')
                ->on('agents')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('conversion_transactions');
    }
};
