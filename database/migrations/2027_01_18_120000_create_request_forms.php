<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Forms people outside the company fill in from a public link, and what
 * they sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('token', 32)->unique();
            $table->string('name', 120);
            $table->text('intro')->nullable();
            $table->string('thanks', 500)->nullable();
            // Becomes a possible client, or a task in project_id.
            $table->string('target', 10);
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            // Who follows up what comes in.
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('asks');
            $table->json('questions');
            $table->boolean('open')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('form_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_form_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('organization', 150)->nullable();
            $table->text('message');
            $table->json('answers');
            $table->foreignId('lead_id')->nullable()->constrained('erp_leads')->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['request_form_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_entries');
        Schema::dropIfExists('request_forms');
    }
};
