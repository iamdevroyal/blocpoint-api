<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates wallets, currencies, and wallet_holds tables on the core database.
 *
 * wallets       — one per agent per currency (NGN, USDT, USDC)
 * currencies    — reference table for supported currencies
 * wallet_holds  — temporary holds placed during pending transactions
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        // 1. Currencies reference table
        Schema::connection('core')->create('currencies', function (Blueprint $table) {
            $table->string('currency_code', 10)->primary();
            $table->string('name', 100);
            $table->string('symbol', 10);
            $table->unsignedTinyInteger('decimals')->default(2);
            $table->boolean('is_active')->default(true);
        });

        // 2. Wallets table
        Schema::connection('core')->create('wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->string('currency', 10)->default('NGN');

            // Human-readable wallet tag for P2P transfers (e.g. BLP-FX9K2-NGN)
            // Nullable on creation; generated and set immediately after insert.
            $table->string('wallet_tag', 25)->nullable()->unique();

            $table->decimal('available_balance', 19, 4)->default(0);
            $table->decimal('pending_balance', 19, 4)->default(0);
            $table->string('status', 20)->default('active');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestampsTz();

            $table->unique(['agent_id', 'currency'], 'uq_wallets_agent_currency');
            $table->index('agent_id', 'idx_wallets_agent');
            $table->index('status',   'idx_wallets_status');
        });

        // 3. Wallet holds — temporary holds for pending transactions
        Schema::connection('core')->create('wallet_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('wallet_id');
            $table->decimal('amount', 19, 4);
            $table->string('reason', 100);
            $table->uuid('reference_id')->nullable();
            $table->string('status', 20)->default('active'); // active, released, converted
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->timestampsTz();

            $table->foreign('wallet_id')
                ->references('id')
                ->on('wallets')
                ->cascadeOnDelete();

            $table->index('wallet_id',    'idx_wallet_holds_wallet');
            $table->index('status',       'idx_wallet_holds_status');
            $table->index('reference_id', 'idx_wallet_holds_reference');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('wallet_holds');
        Schema::connection('core')->dropIfExists('wallets');
        Schema::connection('core')->dropIfExists('currencies');
    }
};
