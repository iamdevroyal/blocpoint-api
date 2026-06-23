<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'admin';

    public function up(): void
    {
        Schema::connection('admin')->create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Machine-readable slug: super_admin, kyc_reviewer, risk_analyst, support, finance
            $table->string('name')->unique();
            $table->string('display_name');
            $table->text('description')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::connection('admin')->dropIfExists('roles');
    }
};
