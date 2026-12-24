<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How far a chat has reached each person's web page or app, whether or
 * not they opened it: the delivered marks. What they read is in
 * last_read_message_id, and counts as delivered too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_members', function (Blueprint $table) {
            $table->unsignedBigInteger('last_delivered_message_id')->nullable()->after('last_read_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('conversation_members', function (Blueprint $table) {
            $table->dropColumn('last_delivered_message_id');
        });
    }
};
