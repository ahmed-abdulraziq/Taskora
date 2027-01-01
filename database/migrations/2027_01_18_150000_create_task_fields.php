<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project's own fields for its tasks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('kind', 10);
            $table->json('options');
            // Shown on the project's list too, not only inside the task.
            $table->boolean('on_list')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'name']);
        });

        Schema::table('tasks', function (Blueprint $table) {
            // Field id => value.
            $table->json('field_values')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', fn (Blueprint $table) => $table->dropColumn('field_values'));
        Schema::dropIfExists('task_fields');
    }
};
