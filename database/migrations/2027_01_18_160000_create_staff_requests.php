<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What people ask their company for, other than leave and money: a
 * device, a letter. The company says which kinds there are and who
 * approves each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('description', 500)->nullable();
            $table->string('approval', 10);
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('questions');
            $table->boolean('open')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('staff_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // As it was when it was asked for.
            $table->string('name', 80);
            $table->json('answers');
            $table->text('note')->nullable();
            $table->string('status', 10);
            // Who it waits for: the person's manager, then approver_id, or
            // whoever runs requests when that's empty.
            $table->string('stage', 10);
            $table->string('approval', 10);
            $table->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('decisions');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status', 'stage']);
            $table->index(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_requests');
        Schema::dropIfExists('request_types');
    }
};
