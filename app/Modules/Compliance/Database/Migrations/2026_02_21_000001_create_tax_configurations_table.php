<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('tax_configurations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->unique();
            $table->string('tin', 50)->nullable();
            $table->string('business_registration', 100)->nullable();
            $table->string('filing_frequency', 20)->default('monthly'); // monthly, quarterly, annual
            $table->boolean('auto_remittance')->default(false);
            $table->boolean('notification_enabled')->default(true);
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->index('agent_id');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('tax_configurations');
    }
};
