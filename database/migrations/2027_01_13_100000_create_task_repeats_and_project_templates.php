<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks that repeat, and projects kept as templates for new ones.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_repeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // The latest task of the series: the next one is copied from it.
            $table->foreignId('task_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('frequency', 20);
            // The day the current series counts from, and how many steps on
            // the next task is: a 31st stays a 31st after February.
            $table->date('anchor_on');
            $table->unsignedInteger('step');
            $table->date('next_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'next_on']);
        });

        Schema::create('project_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->json('content');
            $table->unsignedInteger('tasks_count');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_templates');
        Schema::dropIfExists('task_repeats');
    }
};
