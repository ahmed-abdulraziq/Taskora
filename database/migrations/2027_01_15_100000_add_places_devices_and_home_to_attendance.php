<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a company makes sure people are at work when they clock in: places
 * on the map, registered devices, or both, and days worked from home.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_work_places', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->unsignedSmallInteger('radius');
            $table->timestamps();
        });

        Schema::create('erp_attendance_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Whose it is; everyone's when empty.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->char('token_hash', 64);
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'token_hash']);
        });

        Schema::create('erp_home_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            // Until further notice when empty.
            $table->date('ends_on')->nullable();
            // ISO days of the week, or every day when empty.
            $table->json('weekdays')->nullable();
            $table->string('reason', 500)->nullable();
            $table->string('status', 20);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'starts_on']);
            $table->index(['company_id', 'status']);
        });

        Schema::table('erp_settings', fn (Blueprint $table) => $table->string('attendance_check', 20)->default('none'));

        Schema::table('erp_attendance', function (Blueprint $table) {
            // office or home; empty when it wasn't checked.
            $table->string('came_from', 10)->nullable();
            $table->foreignId('work_place_id')->nullable()->constrained('erp_work_places')->nullOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('erp_attendance_devices')->nullOnDelete();
            // They clocked out without being seen at the company.
            $table->boolean('left_elsewhere')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('erp_attendance', function (Blueprint $table) {
            $table->dropConstrainedForeignId('work_place_id');
            $table->dropConstrainedForeignId('device_id');
            $table->dropColumn(['came_from', 'left_elsewhere']);
        });
        Schema::table('erp_settings', fn (Blueprint $table) => $table->dropColumn('attendance_check'));

        foreach (['erp_home_requests', 'erp_attendance_devices', 'erp_work_places'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
