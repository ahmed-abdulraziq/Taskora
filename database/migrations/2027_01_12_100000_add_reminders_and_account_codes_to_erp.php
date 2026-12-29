<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reminders to clients whose statements are overdue, and the numbers the
 * company's accountant gives its accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            $table->boolean('remind_clients')->default(false)->after('quote_valid_days');
            $table->json('account_codes')->nullable()->after('locked_until');
        });

        Schema::table('erp_documents', function (Blueprint $table) {
            $table->unsignedTinyInteger('reminders')->default(0)->after('viewed_at');
            $table->timestamp('reminded_at')->nullable()->after('reminders');
        });
    }

    public function down(): void
    {
        Schema::table('erp_documents', fn (Blueprint $table) => $table->dropColumn(['reminders', 'reminded_at']));
        Schema::table('erp_settings', fn (Blueprint $table) => $table->dropColumn(['remind_clients', 'account_codes']));
    }
};
