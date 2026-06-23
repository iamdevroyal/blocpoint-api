<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('firs_submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('tax_summary_id');
            $table->string('tin', 50);
            $table->integer('period_month');
            $table->integer('period_year');
            $table->decimal('income_amount', 19, 4);
            $table->decimal('tax_amount', 19, 4);
            $table->string('firs_reference', 100)->nullable();
            $table->string('status', 20)->default('pending'); // pending, submitted, confirmed, failed
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->foreign('tax_summary_id')->references('id')->on('tax_summaries')->onDelete('cascade');
            $table->index('agent_id');
            $table->index(['period_year', 'period_month']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('firs_submissions');
    }
};
