<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Clients and billable work (T-508): the companies a company works for,
 * which client each project is for and whether its time is billed, and
 * comments kept from Guests (a client added to their project).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_email')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->after('company_id')->constrained()->nullOnDelete();
            $table->boolean('billable')->default(false)->after('status');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->boolean('internal')->default(false)->after('body');
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->boolean('internal')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn('internal');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn('internal');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropConstrainedForeignId('client_id');
            $table->dropColumn('billable');
        });

        Schema::dropIfExists('clients');
    }
};
