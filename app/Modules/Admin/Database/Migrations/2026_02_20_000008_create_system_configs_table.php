<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'admin';

    public function up(): void
    {
        Schema::connection('admin')->create('system_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Dot-notation key: kyc.max_pending_days, transfer.daily_limit_override
            $table->string('key')->unique();
            $table->text('value');
            // Determines how value is cast on retrieval: string, boolean, integer, float, json
            $table->string('type', 20)->default('string');
            $table->text('description')->nullable();
            // If true, value is stored encrypted and auto-decrypted on read
            $table->boolean('is_encrypted')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('admin_users')->onDelete('set null');
            $table->timestampsTz();

            $table->index('key');
        });
    }

    public function down(): void
    {
        Schema::connection('admin')->dropIfExists('system_configs');
    }
};
