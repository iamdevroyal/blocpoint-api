<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates transactions and transaction_states tables on the core database.
 *
 * transactions       — immutable record per financial operation
 * transaction_states — state machine audit trail (pending → completed → reversed, etc.)
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        // 1. Transactions table
        Schema::connection('core')->create('transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('wallet_id');
            $table->string('reference', 50)->unique();
            $table->string('external_reference', 100)->nullable();
            $table->string('type', 50);      // transfer, internal_transfer, payment, cash_in, cash_out, stablecoin_buy, stablecoin_sell
            $table->string('direction', 6);  // debit | credit
            $table->decimal('amount', 19, 4);
            $table->decimal('fee', 19, 4)->default(0);
            $table->decimal('total_amount', 19, 4);
            $table->string('currency', 10)->default('NGN');
            $table->string('status', 20)->default('pending');
            $table->uuid('recipient_id')->nullable();       // for internal transfers
            $table->string('recipient_label')->nullable();   // masked phone/email/bank
            $table->jsonb('metadata')->nullable();
            $table->timestampsTz();

            $table->index('agent_id',             'idx_txn_agent');
            $table->index('wallet_id',            'idx_txn_wallet');
            $table->index('reference',            'idx_txn_reference');
            $table->index('type',                 'idx_txn_type');
            $table->index('status',               'idx_txn_status');
            $table->index('created_at',           'idx_txn_created');
            $table->index('recipient_id',         'idx_txn_recipient');
        });

        // 2. Transaction state audit trail
        Schema::connection('core')->create('transaction_states', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('transaction_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('reason')->nullable();
            $table->uuid('actor_id')->nullable();  // agent or admin who triggered
            $table->string('actor_type', 20)->nullable(); // agent | admin | system
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->cascadeOnDelete();

            $table->index('transaction_id', 'idx_txn_states_txn');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('transaction_states');
        Schema::connection('core')->dropIfExists('transactions');
    }
};
