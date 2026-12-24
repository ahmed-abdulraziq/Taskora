<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * People who may become clients, what happened with each, and the quotes
 * written for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('contact_name', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('source', 20)->nullable();
            $table->string('stage', 20);
            // A guess, in the company's currency.
            $table->decimal('value', 14, 2)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('next_step', 200)->nullable();
            $table->date('next_on')->nullable();
            // Its owner was told about next_on; another day clears it.
            $table->timestamp('reminded_at')->nullable();
            $table->text('note')->nullable();
            $table->string('lost_reason', 500)->nullable();
            $table->timestamp('closed_at')->nullable();
            // The client it became.
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'stage']);
            $table->index(['company_id', 'next_on']);
        });

        Schema::create('erp_lead_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained('erp_leads')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The stage it moved to, or null for something written.
            $table->string('stage', 20)->nullable();
            $table->text('body')->nullable();
            $table->timestamps();
        });

        Schema::table('erp_documents', function (Blueprint $table) {
            $table->foreignId('lead_id')->nullable()->after('source_id')->constrained('erp_leads')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('erp_documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('lead_id'));
        Schema::dropIfExists('erp_lead_notes');
        Schema::dropIfExists('erp_leads');
    }
};
