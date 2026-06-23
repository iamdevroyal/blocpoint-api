<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'admin';

    public function up(): void
    {
        Schema::connection('admin')->create('admin_user_role', function (Blueprint $table) {
            $table->uuid('admin_user_id');
            $table->uuid('role_id');
            $table->primary(['admin_user_id', 'role_id']);
            $table->foreign('admin_user_id')->references('id')->on('admin_users')->onDelete('cascade');
            $table->foreign('role_id')->references('id')->on('roles')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::connection('admin')->dropIfExists('admin_user_role');
    }
};
