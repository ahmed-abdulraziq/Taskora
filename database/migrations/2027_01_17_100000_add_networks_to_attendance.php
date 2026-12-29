<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The company's own internet addresses: when set, clocking in at the
 * company also has to come from one of them (OfficeNetwork).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            $table->json('attendance_networks')->nullable()->after('attendance_check');
        });
    }

    public function down(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            $table->dropColumn('attendance_networks');
        });
    }
};
