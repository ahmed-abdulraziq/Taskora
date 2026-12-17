<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (T-406 to T-409, T-115): the company file library.
 *
 * - folders: a tree per company. Each root is the company's files, one
 *   department, one project or one person's "My files"; plain folders sit
 *   under them. "path" holds the ids from the root down (/1/4/9/), so a
 *   folder's whole subtree is one LIKE query.
 * - files and file_versions: a file is its current version; uploading the
 *   same name into the same folder adds a version.
 * - access_grants: access given to a person (or an outside email) on one
 *   folder or file, on top of what the folder's kind gives by default.
 * - access_requests: someone asking for access, for a manager to decide.
 * - file_activities: who opened, downloaded, changed or shared what. Rows
 *   are never changed or removed from the app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('folders')->cascadeOnDelete();
            // company / department / project / personal for roots, folder below them.
            $table->string('kind', 20)->default('folder');
            $table->string('name');
            $table->string('path', 500)->default('/');
            $table->foreignId('department_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            // The person whose "My files" this is (personal roots only).
            $table->foreignId('owner_id')->nullable()->constrained('users')->cascadeOnDelete();
            // The folder that holds one task's attachments.
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            // Restricted: nothing above it reaches in; only people named on it.
            $table->boolean('restricted')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'kind']);
            $table->index(['company_id', 'path']);
            $table->index(['parent_id', 'name']);
        });

        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('folder_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('extension', 20)->nullable();
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('restricted')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['folder_id', 'name']);
            $table->index(['company_id', 'deleted_at']);
            $table->index('task_id');
        });

        Schema::create('file_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('file_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('disk', 40);
            $table->string('path', 500);
            $table->unsignedBigInteger('size');
            $table->string('mime_type', 120)->nullable();
            // A restored version points at the stored copy it reuses, so the
            // bytes are counted (and deleted) once.
            $table->foreignId('copy_of_id')->nullable()->constrained('file_versions')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['file_id', 'number']);
        });

        Schema::create('access_grants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // folder or file.
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            // An outside email, for a share link to someone with no account here.
            $table->string('email')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            // view / comment / edit / manage.
            $table->string('level', 20);
            $table->boolean('allow_download')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['company_id', 'user_id']);
            $table->index('expires_at');
        });

        Schema::create('access_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('level', 20);
            $table->string('message', 500)->nullable();
            // pending / approved / rejected.
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('file_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Who acted through a share link, when it wasn't a member.
            $table->string('email')->nullable();
            $table->string('action', 40);
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            // The folder it happened in, kept for filtering after a move.
            $table->unsignedBigInteger('folder_id')->nullable();
            $table->string('subject_name')->nullable();
            $table->json('data')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['company_id', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['company_id', 'user_id']);
            $table->index(['company_id', 'folder_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('file_activities');
        Schema::dropIfExists('access_requests');
        Schema::dropIfExists('access_grants');
        Schema::dropIfExists('file_versions');
        Schema::dropIfExists('files');
        Schema::dropIfExists('folders');
    }
};
