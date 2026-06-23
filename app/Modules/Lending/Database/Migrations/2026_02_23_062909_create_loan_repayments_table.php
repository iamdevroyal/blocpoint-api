<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::connection('core')->create('loan_repayments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('loan_id')->index();
            $table->decimal('amount', 15, 2);
            $table->enum('payment_method', ['wallet_deduction', 'scheduled'])->default('wallet_deduction');
            $table->string('reference')->unique();
            $table->enum('status', ['completed', 'failed'])->default('completed');
            $table->timestamps();

            $table->foreign('loan_id')->references('id')->on('loans')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('loan_repayments');
    }
};
