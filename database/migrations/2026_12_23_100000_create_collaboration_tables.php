<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Collaboration (T-401 to T-403): comments on tasks and projects with
 * mentions and files, the activity log, and notification settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A comment on a task, or on the project itself when task_id is null.
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamp('edited_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'task_id', 'id']);
        });

        Schema::create('comment_mentions', function (Blueprint $table) {
            $table->foreignId('comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->primary(['comment_id', 'user_id']);
        });

        // Files attached to a comment. They live in the task's or the
        // project's folder like any attachment, with its permissions.
        Schema::create('comment_files', function (Blueprint $table) {
            $table->foreignId('comment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();

            $table->primary(['comment_id', 'file_id']);
        });

        // Who changed what on a project or a task. The values are kept as
        // they were (names, not ids), so the history reads the same later.
        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['project_id', 'id']);
            $table->index(['task_id', 'id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable();
        });

        // The due date a reminder went out for, so each one is sent once.
        Schema::table('tasks', function (Blueprint $table) {
            $table->date('due_reminded_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropColumn('due_reminded_on');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });

        Schema::dropIfExists('activities');
        Schema::dropIfExists('comment_files');
        Schema::dropIfExists('comment_mentions');
        Schema::dropIfExists('comments');
    }
};
