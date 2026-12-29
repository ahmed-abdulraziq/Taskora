<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online meetings on the company's own account (T-305 to T-309, T-503):
 * each company connects its own Microsoft Teams (and later Google Meet)
 * app and organizer account; meetings made there keep the online
 * meeting's id, and its attendance report is kept per person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // teams (and google_meet later).
            $table->string('provider', 20);
            // The company's own app: Microsoft tenant, client id and secret.
            $table->string('tenant_id')->nullable();
            $table->string('client_id')->nullable();
            // Encrypted; never sent to the browser or written to a log.
            $table->text('client_secret')->nullable();
            $table->date('secret_expires_on')->nullable();
            $table->timestamp('secret_reminded_at')->nullable();
            $table->boolean('enabled')->default(false);
            // untested, active or failed: the last connection test.
            $table->string('status', 20)->default('untested');
            $table->string('status_reason', 40)->nullable();
            $table->timestamp('tested_at')->nullable();
            // The one account meetings are made in, signed in once.
            $table->string('organizer_email')->nullable();
            $table->string('organizer_name')->nullable();
            $table->string('organizer_account_id')->nullable();
            $table->text('organizer_refresh_token')->nullable();
            // connected or needs_reconnect.
            $table->string('organizer_status', 20)->nullable();
            $table->timestamp('organizer_connected_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'provider']);
        });

        Schema::table('meetings', function (Blueprint $table) {
            // created (by Taskora) or linked (an existing online meeting).
            $table->string('created_via', 20)->nullable()->after('external_id');
            // Why the service refused to make the online meeting, if it did.
            $table->string('online_error', 40)->nullable()->after('created_via');
            // Attendance is read 15 minutes, 1, 6 and 24 hours after the end.
            $table->unsignedTinyInteger('attendance_checks')->default(0)->after('reminded_at');
            $table->timestamp('attendance_check_at')->nullable()->after('attendance_checks');
            $table->timestamp('attendance_synced_at')->nullable()->after('attendance_check_at');

            $table->index(['provider', 'attendance_check_at']);
        });

        Schema::create('meeting_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            // The member matched by email; null when nobody matched.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable();
            $table->string('name');
            $table->string('role', 40)->nullable();
            $table->timestamp('joined_at');
            $table->timestamp('left_at');
            $table->unsignedInteger('duration_seconds');
            $table->timestamps();

            $table->index(['meeting_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_attendance_records');

        Schema::table('meetings', function (Blueprint $table) {
            $table->dropIndex(['provider', 'attendance_check_at']);
            $table->dropColumn(['created_via', 'online_error', 'attendance_checks', 'attendance_check_at', 'attendance_synced_at']);
        });

        Schema::dropIfExists('meeting_connections');
    }
};
