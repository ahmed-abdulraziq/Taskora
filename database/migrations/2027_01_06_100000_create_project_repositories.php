<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| The GitHub repositories linked to a project, and what happened in them:
| pushes, pull requests, reviews, issues, comments, branches, releases and
| workflow runs, whether or not they name a task.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_repositories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('repository', 200);
            // GitHub's names ignore case: this is the name in lower case.
            $table->string('repository_key', 200);
            // GitHub's own id, from the first delivery: it survives a rename.
            $table->unsignedBigInteger('github_id')->nullable();
            $table->timestamp('last_delivery_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'repository_key']);
            $table->index(['company_id', 'repository_key']);
            $table->index(['company_id', 'github_id']);
        });

        Schema::create('github_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('repository', 200);
            // A pull request or issue as #12, a branch, a tag or a workflow.
            $table->string('ref', 255)->nullable();
            $table->string('title', 500)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('author', 100)->nullable();
            // A push's commits, or the start of a comment.
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('github_events');
        Schema::dropIfExists('project_repositories');
    }
};
