<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a manager writes about someone's year, or part of one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewer_name');
            // The first day of its first and last months.
            $table->date('from_month');
            $table->date('to_month');
            $table->string('level', 12)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improve')->nullable();
            $table->text('goals')->nullable();
            // The numbers as they were when it was shared.
            $table->json('numbers')->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->text('reply')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_reviews');
    }
};
