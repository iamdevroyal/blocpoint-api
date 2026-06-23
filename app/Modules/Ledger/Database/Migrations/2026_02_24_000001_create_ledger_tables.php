<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the accounts, ledger_entries, and ledger_lines tables.
 *
 * accounts       — chart of accounts (dependency for ledger_lines)
 * ledger_entries — journal headers (one per financial event)
 * ledger_lines   — individual debit/credit lines (must balance per entry)
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        // 1. Chart of accounts
        Schema::connection('core')->create('accounts', function (Blueprint $table) {
            $table->string('account_code', 50)->primary();
            $table->string('name', 255);
            $table->string('type', 20); // asset, liability, revenue, expense, equity
            $table->string('parent_code', 50)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('created_at')->useCurrent();

        });

        Schema::connection('core')->table('accounts', function (Blueprint $table) {
            $table->foreign('parent_code')
            ->references('account_code')
            ->on('accounts')
            ->nullOnDelete();
        });

        // 2. Ledger entries (journal headers)
        Schema::connection('core')->create('ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('correlation_id');
            $table->uuid('txn_id')->nullable();
            $table->string('entry_type', 50);
            $table->text('description');
            $table->string('status', 20)->default('posted'); // posted | reversed
            $table->timestamp('created_at')->useCurrent();

            $table->index('correlation_id', 'idx_ledger_entries_correlation');
            $table->index('txn_id',         'idx_ledger_entries_txn');
            $table->index('created_at',     'idx_ledger_entries_created');
        });

        // 3. Ledger lines (individual debit/credit per entry)
        Schema::connection('core')->create('ledger_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('entry_id');
            $table->string('account_code', 50);
            $table->uuid('wallet_id')->nullable();
            $table->string('dr_cr', 6);    // debit | credit
            $table->decimal('amount', 19, 4);
            $table->text('description')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('entry_id')
                ->references('id')
                ->on('ledger_entries')
                ->cascadeOnDelete();

            // Note: account_code is a logical FK; not enforced via DB constraint
            // to avoid issues when running migrations in different environments.

            $table->index('entry_id',     'idx_ledger_lines_entry');
            $table->index('wallet_id',    'idx_ledger_lines_wallet');
            $table->index('account_code', 'idx_ledger_lines_account');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('ledger_lines');
        Schema::connection('core')->dropIfExists('ledger_entries');
        Schema::connection('core')->dropIfExists('accounts');
    }
};
