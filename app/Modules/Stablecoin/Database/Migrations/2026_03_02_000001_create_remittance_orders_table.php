<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the remittance_orders table on the core database.
 *
 * Tracks cross-border remittance operations powered by Yellow Card Payments API.
 * Each row represents one send — quote lifecycle from pending through to completed/failed.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('remittance_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('transaction_id')->unique();
            $table->string('yc_payment_id', 100)->nullable();          // Yellow Card payments/{id}
            $table->string('sequence_id', 100)->unique();               // Our idempotency key
            $table->string('destination_country', 5);                   // ISO 3166-2: KE, UG, TZ...
            $table->string('destination_currency', 5);                  // KES, UGX, TZS...
            $table->decimal('usd_amount', 18, 2);                       // Sender pays USD
            $table->decimal('local_amount', 18, 2);                     // Recipient gets local
            $table->decimal('exchange_rate', 20, 6);                    // USD/local at quote time
            $table->string('channel_id', 60);                           // YC channel identifier
            $table->string('channel_type', 20)->default('bank_transfer'); // bank_transfer | mobile_money
            $table->jsonb('recipient');                                  // KYC + destination details
            $table->string('status', 20)->default('quote_pending');     // See RemittanceOrder::STATUS_*
            $table->jsonb('yc_response')->nullable();                   // Full YC API response
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            // Foreign keys
            $table->foreign('agent_id')
                ->references('id')
                ->on('agents')
                ->cascadeOnDelete();

            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->cascadeOnDelete();

            // Indexes for common queries
            $table->index('agent_id',             'idx_remit_agent');
            $table->index('yc_payment_id',         'idx_remit_yc_payment');
            $table->index('sequence_id',           'idx_remit_sequence');
            $table->index('status',                'idx_remit_status');
            $table->index('destination_country',   'idx_remit_country');
            $table->index('created_at',            'idx_remit_created');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('remittance_orders');
    }
};
