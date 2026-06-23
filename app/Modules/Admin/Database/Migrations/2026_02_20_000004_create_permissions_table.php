<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'admin';

    public function up(): void
    {
        Schema::connection('admin')->create('permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Slug format: {module}.{action} e.g. agents.view, kyc.approve, transactions.reverse
            $table->string('name')->unique();
            $table->string('display_name');
            // Which domain module this permission belongs to
            $table->string('module', 50);
            // The action: view, create, update, suspend, approve, reject, reverse
            $table->string('action', 50);
            $table->timestampsTz();

            $table->index('module');
        });
    }

    public function down(): void
    {
        Schema::connection('admin')->dropIfExists('permissions');
    }
};
