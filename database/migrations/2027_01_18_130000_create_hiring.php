<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jobs on a company's public page, and who applied to them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->text('description');
            $table->string('kind', 12);
            $table->string('place', 10);
            $table->string('city', 100)->nullable();
            // As the company wants to say it: "15,000 to 20,000 EGP".
            $table->string('pay', 100)->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            // Who's told about each application.
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('questions');
            $table->boolean('open')->default(true);
            // The last day to apply.
            $table->date('closes_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_opening_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('email');
            $table->string('phone', 40);
            $table->string('link')->nullable();
            $table->text('message')->nullable();
            $table->json('answers');
            $table->string('cv_disk', 40);
            $table->string('cv_path');
            $table->string('cv_name', 200);
            $table->string('cv_mime', 120)->nullable();
            $table->unsignedBigInteger('cv_size');
            $table->string('stage', 12);
            $table->foreignId('invitation_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['job_opening_id', 'stage', 'id']);
            $table->index(['company_id', 'email']);
        });

        Schema::create('job_application_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // A stage it moved to, or what someone wrote.
            $table->string('stage', 12)->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_application_notes');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_openings');
    }
};
