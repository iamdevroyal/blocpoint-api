<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates transfers and beneficiaries tables on the core database.
 *
 * transfers      — NIP transfer detail record (1:1 with transactions)
 * beneficiaries  — saved bank account recipients per agent
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        // 1. Beneficiaries (must exist before transfers FK)
        Schema::connection('core')->create('beneficiaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->string('bank_code', 10);
            $table->string('bank_name', 100);
            $table->string('account_number', 20);
            $table->string('account_name', 100);
            $table->string('nickname', 50)->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->timestampsTz();

            $table->index('agent_id', 'idx_ben_agent');
            $table->index(['agent_id', 'account_number'], 'idx_ben_agent_acct');
        });

        // 2. Transfers
        Schema::connection('core')->create('transfers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('transaction_id')->unique();
            $table->uuid('beneficiary_id')->nullable();
            $table->string('bank_code', 10);
            $table->string('bank_name', 100);
            $table->string('account_number', 20);
            $table->string('account_name', 100);
            $table->string('narration', 255)->nullable();
            $table->string('session_id', 100)->nullable();   // NIP session ID
            $table->jsonb('nip_response')->nullable();        // Full NIP gateway response
            $table->timestampsTz();

            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->cascadeOnDelete();

            $table->index('session_id', 'idx_transfer_session');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('transfers');
        Schema::connection('core')->dropIfExists('beneficiaries');
    }
};
