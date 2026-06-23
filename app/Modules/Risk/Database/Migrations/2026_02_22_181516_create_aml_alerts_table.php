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
        Schema::connection('core')->create('aml_alerts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('transaction_id')->nullable();
            $table->string('alert_type');
            $table->string('severity'); // low, medium, high, critical
            $table->string('status')->default('open'); // open, investigating, resolved
            $table->text('resolution_notes')->nullable();
            $table->uuid('resolved_by')->nullable(); // admin user ID
            $table->timestamps();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->foreign('transaction_id')->references('id')->on('transactions')->onDelete('set null');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('aml_alerts');
    }
};
