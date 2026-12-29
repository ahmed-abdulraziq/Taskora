<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprints and the backlog (T-501), and a daily snapshot of each running
 * sprint's open work for its burndown (T-502).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('goal', 500)->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            // planned, active or completed; one active sprint per project.
            $table->string('status', 16)->default('planned');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            // What the sprint took on when it started, and what it finished.
            $table->unsignedInteger('committed_points')->nullable();
            $table->unsignedInteger('committed_tasks')->nullable();
            $table->unsignedInteger('completed_points')->nullable();
            $table->unsignedInteger('completed_tasks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['company_id', 'status']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('sprint_id')->nullable()->after('milestone_id')->constrained()->nullOnDelete();
        });

        Schema::create('sprint_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sprint_id')->constrained()->cascadeOnDelete();
            // The company's local day; the day's last reading stays.
            $table->date('day');
            $table->unsignedInteger('total_points')->default(0);
            $table->unsignedInteger('remaining_points')->default(0);
            $table->unsignedInteger('total_tasks')->default(0);
            $table->unsignedInteger('remaining_tasks')->default(0);
            $table->timestamps();

            $table->unique(['sprint_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sprint_snapshots');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sprint_id');
        });

        Schema::dropIfExists('sprints');
    }
};
