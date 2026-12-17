<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3: time entries (timer and manual), weekly timesheets with their
 * approval, the company's first day of the week, and a small audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            // 0 = Sunday ... 6 = Saturday (Carbon's numbering).
            $table->unsignedTinyInteger('week_starts_on')->default(0)->after('work_week');
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            // The company's calendar day the time counts for.
            $table->date('spent_on');
            // Set for timer entries; manual entries have only a duration.
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->default(0);
            // Equals user_id while the timer runs, so the database itself
            // refuses a second running timer for the same person.
            $table->foreignId('running_user_id')->nullable()->unique()->constrained('users')->cascadeOnDelete();
            $table->string('source', 20)->default('manual');
            $table->string('note', 500)->nullable();
            $table->boolean('billable')->default(false);
            $table->timestamp('long_running_notified_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'spent_on']);
            $table->index(['company_id', 'project_id', 'spent_on']);
            $table->index('task_id');
        });

        Schema::create('timesheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('total_seconds')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'week_start']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('timesheets');
        Schema::dropIfExists('time_entries');

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('week_starts_on');
        });
    }
};
