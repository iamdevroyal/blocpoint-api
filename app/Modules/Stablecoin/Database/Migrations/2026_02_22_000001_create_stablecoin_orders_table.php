<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the stablecoin_orders table on the core database.
 *
 * stablecoin_orders — tracks buy/sell crypto operations via Yellow Card.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('stablecoin_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('transaction_id')->unique();
            $table->string('order_type', 10);                // buy | sell
            $table->string('crypto_currency', 10);           // USDT, USDC
            $table->decimal('crypto_amount', 20, 8);
            $table->decimal('fiat_amount', 18, 2);
            $table->decimal('exchange_rate', 20, 8);
            $table->string('wallet_address', 200)->nullable(); // external crypto address (buy)
            $table->string('yellow_card_order_id', 100)->nullable(); // YC order/collection ID
            $table->jsonb('yellow_card_response')->nullable(); // full YC API response
            $table->string('status', 20)->default('pending');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->cascadeOnDelete();

            $table->index('yellow_card_order_id', 'idx_sc_yc_order');
            $table->index('status', 'idx_sc_status');
            $table->index('order_type', 'idx_sc_type');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('stablecoin_orders');
    }
};
