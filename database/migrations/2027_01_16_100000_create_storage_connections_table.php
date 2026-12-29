<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A company's own online storage: its files go there instead of the
 * platform's. A company can have several, since files stay where they were
 * stored until they are moved, but new ones go to the active one only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storage_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 40);
            // Keys or tokens, encrypted. Never shown again, never exported.
            $table->text('credentials')->nullable();
            // Where in the storage: bucket, region, account, folder.
            $table->json('settings')->nullable();
            // What people know it by: the signed-in email, or the bucket.
            $table->string('account_name')->nullable();
            $table->string('account_id')->nullable();
            $table->boolean('active')->default(false);
            // Why it last failed, empty while it works.
            $table->string('problem', 40)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storage_connections');
    }
};
