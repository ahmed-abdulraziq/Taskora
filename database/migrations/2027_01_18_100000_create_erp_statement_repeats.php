<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Statements of dues that come back every month, quarter or year.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_statement_repeats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 20);
            // Which months each statement says it covers, if any.
            $table->string('covers', 20)->nullable();
            // The first one's day, and how many turns on the next one is: a
            // 31st stays a 31st after February.
            $table->date('anchor_on');
            $table->unsignedInteger('step');
            $table->date('next_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'next_on']);
        });

        Schema::table('erp_documents', function (Blueprint $table) {
            $table->foreignId('repeat_id')->nullable()->after('lead_id')->constrained('erp_statement_repeats')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('erp_documents', fn (Blueprint $table) => $table->dropConstrainedForeignId('repeat_id'));
        Schema::dropIfExists('erp_statement_repeats');
    }
};
