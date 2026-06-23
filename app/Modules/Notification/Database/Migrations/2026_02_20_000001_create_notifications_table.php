<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the notifications table on the core database.
 *
 * notifications — tracks all outbound SMS, email, and push notifications.
 */
return new class extends Migration
{
    protected $connection = 'core';

    public function up(): void
    {
        Schema::connection('core')->create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('agent_id');
            $table->string('type', 50);                   // transaction_receipt, transfer_alert, etc.
            $table->string('channel', 10);                // sms, email, push
            $table->string('recipient', 200);             // phone, email, device_token
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->string('status', 20)->default('pending'); // pending, sent, failed
            $table->timestampTz('sent_at')->nullable();
            $table->text('error_message')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestampsTz();

            $table->index('agent_id', 'idx_notif_agent');
            $table->index('status', 'idx_notif_status');
            $table->index(['agent_id', 'is_read'], 'idx_notif_agent_read');
        });
    }

    public function down(): void
    {
        Schema::connection('core')->dropIfExists('notifications');
    }
};
