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
        Schema::connection('analytics')->create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id')->nullable()->index(); // Null for system reports
            $table->string('type'); // e.g., 'settlement', 'transactions', 'performance'
            $table->string('status')->index(); // 'pending', 'processing', 'completed', 'failed'
            $table->json('parameters')->nullable(); // e.g., {"start_date": "...", "end_date": "..."}
            $table->string('file_path')->nullable(); // Path to S3/local export
            $table->text('error_message')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('analytics')->dropIfExists('reports');
    }
};
