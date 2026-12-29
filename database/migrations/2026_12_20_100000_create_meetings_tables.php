<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meetings (T-310 to T-314): meetings with or without a project, their
 * attendees and answers, agenda, minutes and action items, repeating
 * series, attendance and the time it suggests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // daily (work days only), weekly or biweekly.
            $table->string('frequency', 20);
            $table->date('until');
            // Days left out of the series (Y-m-d, company calendar).
            $table->json('except_dates')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('series_id')->nullable()->constrained('meeting_series')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('organizer_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            // in_person, link or teams. Kept on the meeting, so changing the
            // company's default doesn't touch meetings already made.
            $table->string('provider', 20);
            $table->string('location', 200)->nullable();
            $table->string('join_url', 2048)->nullable();
            $table->string('external_id')->nullable();
            $table->string('status', 20)->default('scheduled');
            // Calendar invite identity, so updates replace the old event.
            $table->uuid('uid')->unique();
            $table->unsignedInteger('sequence')->default(0);
            $table->text('minutes')->nullable();
            $table->text('decisions')->nullable();
            $table->timestamp('minutes_closed_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('folder_id')->nullable()->constrained('folders')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'starts_at']);
            $table->index(['starts_at', 'reminded_at']);
        });

        Schema::create('meeting_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            // A member, or a guest from outside by email.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->string('response', 20)->default('pending');
            $table->timestamp('responded_at')->nullable();
            $table->boolean('attended')->nullable();
            $table->string('attendance_source', 20)->nullable();
            $table->unsignedBigInteger('time_entry_id')->nullable();
            $table->timestamp('time_dismissed_at')->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id']);
            $table->unique(['meeting_id', 'email']);
            $table->index(['company_id', 'user_id']);
        });

        Schema::create('meeting_agenda_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->unsignedSmallInteger('duration_minutes')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('meeting_action_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('time_entries', function (Blueprint $table) {
            // Time logged from a meeting's suggestion (T-312).
            $table->foreignId('meeting_id')->nullable()->after('task_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('time_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('meeting_id');
        });

        Schema::dropIfExists('meeting_action_items');
        Schema::dropIfExists('meeting_agenda_items');
        Schema::dropIfExists('meeting_attendees');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('meeting_series');
    }
};
