<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('tax_summaries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->string('period_type', 20);       // monthly, quarterly, annual
            $table->integer('period_month')->nullable();
            $table->integer('period_quarter')->nullable();
            $table->integer('period_year');
            $table->decimal('total_income', 19, 4)->default(0);
            $table->decimal('total_tax', 19, 4)->default(0);
            $table->json('income_by_type')->nullable();   // {'commission': 10000}
            $table->json('tax_by_type')->nullable();     // {'commission': 500}
            $table->string('payment_status', 20)->default('pending'); // pending, paid, overdue
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('agent_id');
            $table->index(['period_year', 'period_type']);
            $table->index('payment_status');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('tax_summaries');
    }
};
