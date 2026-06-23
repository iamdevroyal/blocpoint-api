<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'admin';

    public function up(): void
    {
        Schema::connection('admin')->create('audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Nullable — some actions are system-initiated (queue jobs, etc.)
            $table->uuid('admin_user_id')->nullable()->index();
            $table->foreign('admin_user_id')->references('id')->on('admin_users')->onDelete('set null');
            // Human-readable action: KycApproved, AgentSuspended, ConfigUpdated
            $table->string('action', 100);
            // Subject of the action: App\Modules\Agent\Models\Agent
            $table->string('subject_type', 200)->nullable();
            // UUID of the subject record (in its own database)
            $table->uuid('subject_id')->nullable();
            // State before change (JSONB for flexibility)
            $table->jsonb('old_values')->nullable();
            // State after change
            $table->jsonb('new_values')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            // created_at only — audit logs are immutable, no updated_at
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index('action');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::connection('admin')->dropIfExists('audit_logs');
    }
};
