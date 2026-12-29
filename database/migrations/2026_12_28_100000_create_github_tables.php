<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| T-505: each company's GitHub webhook (from its own GitHub App, or an
| organization or repository webhook), the pull requests and commits that
| name a task, and the status a project moves a task to when its pull
| request is merged.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('github_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            // The address GitHub sends to: /webhooks/github/{hook_id}.
            $table->string('hook_id', 40)->unique();
            $table->text('secret');
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_delivery_at')->nullable();
            $table->string('last_event', 40)->nullable();
            $table->string('last_repository', 200)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('github_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('task_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('repository', 200);
            // A pull request's number, or a commit's full sha.
            $table->string('external_id', 64);
            $table->string('title', 500);
            $table->string('url', 500);
            $table->string('author', 100)->nullable();
            $table->string('state', 20);
            $table->string('branch', 255)->nullable();
            $table->timestamp('happened_at');
            $table->timestamps();

            $table->unique(['task_id', 'kind', 'repository', 'external_id']);
            $table->index(['company_id', 'kind', 'repository', 'external_id']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('github_merge_status_id')->nullable()->after('billable')
                ->constrained('task_statuses')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('github_merge_status_id');
        });
        Schema::dropIfExists('github_links');
        Schema::dropIfExists('github_connections');
    }
};
