<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company's handbook and announcements, and who read each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('title', 150);
            $table->text('body');
            // Handbook pages are listed under it.
            $table->string('section', 60)->nullable();
            // Kept at the top of the announcements.
            $table->boolean('pinned')->default(false);
            // People say they read it, not only open it.
            $table->boolean('confirm')->default(false);
            // For one department only. When the department goes, nobody but
            // whoever manages the handbook sees it until it's changed.
            $table->boolean('one_department')->default(false);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'kind', 'published_at']);
        });

        Schema::create('company_page_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_page_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('read_at');
            $table->timestamp('confirmed_at')->nullable();

            $table->unique(['company_page_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_page_reads');
        Schema::dropIfExists('company_pages');
    }
};
