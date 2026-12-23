<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * T-506: a project's Microsoft Teams channel, reached through a Workflows
 * webhook. The address is a secret and stored encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('webhook_url');
            $table->json('events');
            $table->unsignedTinyInteger('failures')->default(0);
            $table->string('last_error', 255)->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('company_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_channels');
    }
};
