<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the virtual_card_transactions table.
 *
 * Records every card event: fundings, debit spends, unloads, reversals,
 * and maintenance fees. Enriched transaction data from Bridgecard is stored
 * in the jsonb enriched_data column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('core')->create('virtual_card_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('virtual_card_id')->index();
            $table->uuid('agent_id')->index();
            $table->string('provider_transaction_reference')->nullable()->unique()->index()
                  ->comment('Bridgecard bridgecard_transaction_reference');
            $table->string('client_transaction_reference')->unique()->index()
                  ->comment('Our generated unique reference sent to Bridgecard');
            $table->enum('type', ['fund', 'debit', 'unload', 'reversal', 'maintenance_fee'])
                  ->index();
            $table->unsignedBigInteger('amount')->default(0)
                  ->comment('Amount in cents');
            $table->string('currency', 3)->default('USD');
            $table->enum('status', ['pending', 'successful', 'failed', 'declined'])->default('pending');
            $table->text('description')->nullable();
            $table->string('merchant_name')->nullable();
            $table->string('merchant_logo')->nullable();
            $table->string('merchant_category')->nullable();
            $table->text('decline_reason')->nullable();
            $table->jsonb('enriched_data')->nullable();
            $table->timestamp('transaction_date')->nullable()
                  ->comment('Provider transaction timestamp');
            $table->timestamps();

            $table->foreign('virtual_card_id')->references('id')->on('virtual_cards')->onDelete('cascade');
            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index(['virtual_card_id', 'status']);
            $table->index(['virtual_card_id', 'type']);
            $table->index(['agent_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('virtual_card_transactions');
    }
};
