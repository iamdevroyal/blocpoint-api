<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the savings_transactions table on the core database.
 *
 * Immutable ledger of every debit and credit movement across all savings
 * products. Provides full auditability, reversal support, and reconciliation.
 *
 * Transaction types:
 *   funding          — user funds a vault from wallet
 *   withdrawal       — user withdraws from vault to wallet
 *   interest_credit  — interest posted to vault by InterestEngine
 *   penalty          — penalty deducted on early BlocLock break
 *   round_up         — BlocRound auto-save credit
 *   maturity_payout  — BlocLock principal + interest on maturity
 *
 * Source types:
 *   wallet          — funded from main NGN wallet
 *   transfer        — triggered by a transfer event (BlocRound)
 *   bill_payment    — triggered by a bill payment (BlocRound)
 *   card_spend      — triggered by card spend (BlocRound)
 *   inflow          — triggered by wallet credit (BlocRound)
 *   system          — internal system/job-generated entry
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('savings_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('vault_id');
            $table->string('product_code', 20);
            $table->string('transaction_ref', 80)->unique();       // idempotency anchor
            $table->string('type', 30);                            // see migration doc above
            $table->string('direction', 10);                       // credit | debit
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_before', 15, 2);
            $table->decimal('balance_after', 15, 2);
            $table->string('source_type', 20)->default('wallet'); // see migration doc above
            $table->string('source_ref', 80)->nullable();
            $table->string('narration', 255);
            $table->string('status', 20)->default('completed');   // completed | reversed | pending
            $table->json('metadata')->nullable();
            $table->timestampsTz();

            $table->index('agent_id',        'idx_savings_txn_agent');
            $table->index('vault_id',        'idx_savings_txn_vault');
            $table->index('product_code',    'idx_savings_txn_product');
            $table->index('type',            'idx_savings_txn_type');
            $table->index('direction',       'idx_savings_txn_direction');
            $table->index('status',          'idx_savings_txn_status');
            $table->index('created_at',      'idx_savings_txn_created');

            $table->foreign('vault_id')
                ->references('id')
                ->on('savings_vaults')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('savings_transactions');
    }
};
