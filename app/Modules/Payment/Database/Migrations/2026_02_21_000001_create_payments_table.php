<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the payments table on the core database.
 *
 * payments — SoftPOS card payment detail record (1:1 with transactions).
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('transaction_id')->unique();
            $table->string('intent_id', 100)->unique();     // SoftPOS intent identifier
            $table->string('card_scheme', 20)->nullable();   // visa, mastercard, verve
            $table->string('last_four', 4)->nullable();      // last 4 digits of card PAN
            $table->string('auth_code', 20)->nullable();     // authorization code
            $table->string('rrn', 20)->nullable();           // retrieval reference number
            $table->string('stan', 10)->nullable();          // system trace audit number
            $table->jsonb('acquirer_response')->nullable();  // full SoftPOS/acquirer response
            $table->string('status', 20)->default('pending'); // pending, confirmed, cancelled, failed
            $table->timestampsTz();

            $table->foreign('transaction_id')
                ->references('id')
                ->on('transactions')
                ->cascadeOnDelete();

            $table->index('intent_id', 'idx_payment_intent');
            $table->index('status', 'idx_payment_status');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('payments');
    }
};
