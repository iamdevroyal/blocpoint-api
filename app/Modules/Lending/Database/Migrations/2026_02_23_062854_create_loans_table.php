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
        Schema::connection('core')->create('loans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->index();
            $table->decimal('amount', 15, 2);
            $table->decimal('interest_rate', 5, 2); // e.g., 5.00 for 5%
            $table->decimal('total_repayable', 15, 2);
            $table->integer('tenure_days');
            $table->timestamp('due_date');
            $table->enum('status', ['pending', 'active', 'repaid', 'defaulted', 'rejected'])->default('pending');
            $table->string('disbursement_method')->default('wallet');
            $table->timestamps();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('loans');
    }
};
