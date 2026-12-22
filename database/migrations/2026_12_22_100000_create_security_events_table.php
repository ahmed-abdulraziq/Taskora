<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Security records (H10): what happened to each account (sign-ins,
     * failed ones, password and two-factor changes, device tokens), and
     * where each change in a company's audit log came from.
     */
    public function up(): void
    {
        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            // The email typed at a failed sign-in, which may match nobody.
            $table->string('email')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('ip', 45)->nullable()->after('data');
            $table->index(['company_id', 'action']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'action']);
            $table->dropColumn('ip');
        });

        Schema::dropIfExists('security_events');
    }
};
