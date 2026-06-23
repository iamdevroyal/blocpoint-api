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
        Schema::connection('core')->create('kyc_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->uuid('target_tier_id');
            $table->string('status', 20)->default('pending');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->uuid('reviewed_by')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestampsTz();

            $table->foreign('agent_id')->references('id')->on('agents')->onDelete('cascade');
            $table->foreign('target_tier_id')->references('id')->on('tiers')->onDelete('restrict');
            
            $table->index('status');
        });

        Schema::connection('core')->create('kyc_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('kyc_case_id');
            $table->string('document_type', 50);
            $table->string('file_path', 500);
            $table->integer('file_size');
            $table->string('mime_type', 100);
            $table->timestampTz('uploaded_at')->useCurrent();
            $table->timestampsTz();

            $table->foreign('kyc_case_id')->references('id')->on('kyc_cases')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('core')->dropIfExists('kyc_documents');
        Schema::connection('core')->dropIfExists('kyc_cases');
    }
};
