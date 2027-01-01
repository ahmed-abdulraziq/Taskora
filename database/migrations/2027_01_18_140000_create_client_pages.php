<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One link for each client: how their projects are going, and their
 * quotes and statements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->unique()->constrained()->cascadeOnDelete();
            // Encrypted, to show the link again; found by its hash.
            $table->text('token');
            $table->string('token_hash', 64)->unique();
            $table->boolean('show_documents')->default(false);
            // Their projects that stay off the page.
            $table->json('hidden_projects');
            $table->timestamp('viewed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_pages');
    }
};
