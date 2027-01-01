<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the company owns and lends its people, and who has had each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category', 60)->nullable();
            // A serial number, a plate, a SIM's number.
            $table->string('serial', 100)->nullable();
            $table->string('note', 1000)->nullable();
            // Sold, lost or broken: kept for its history.
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'name']);
        });

        Schema::create('asset_custodies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // For once their account is gone.
            $table->string('person_name');
            $table->date('given_on');
            $table->date('due_on')->nullable();
            $table->string('given_note', 500)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->date('returned_on')->nullable();
            $table->string('returned_note', 500)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['company_asset_id', 'returned_on']);
            $table->index(['company_id', 'user_id', 'returned_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_custodies');
        Schema::dropIfExists('company_assets');
    }
};
