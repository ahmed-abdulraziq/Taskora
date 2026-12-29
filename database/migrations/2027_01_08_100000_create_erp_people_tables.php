<?php

use App\Domain\Erp\Support\PeopleDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ERP's people part: leave with its types, balances and requests,
 * attendance, and salary advances with what was paid back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            // The first day attendance counts; null while it's off.
            $table->date('attendance_from')->nullable()->after('locked_until');
            $table->unsignedSmallInteger('late_grace_minutes')->default(15)->after('attendance_from');
        });

        Schema::create('erp_leave_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('paid')->default(true);
            // Null: no limit, such as sick or unpaid leave.
            $table->decimal('yearly_days', 5, 1)->nullable();
            // Days off inside a leave count too; public holidays never do.
            $table->boolean('counts_weekends')->default(false);
            // Its days also come off this type's balance (casual leave).
            $table->foreignId('parent_id')->nullable()->constrained('erp_leave_types')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        // Where someone's year differs from their type's.
        Schema::create('erp_leave_allowances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('erp_leave_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('days', 5, 1)->nullable();
            // Carried over from last year, or taken before Taskora (minus).
            $table->decimal('adjustment', 5, 1)->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'leave_type_id', 'year'], 'erp_leave_allowances_unique');
        });

        Schema::create('erp_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained('erp_leave_types')->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('part', 10)->default('full'); // full, morning, afternoon
            // Half days, so sums stay whole numbers.
            $table->unsignedSmallInteger('halves');
            $table->string('reason', 500)->nullable();
            $table->string('status', 20);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status', 'starts_on']);
            $table->index(['company_id', 'user_id']);
        });

        // The days a waiting or approved request takes.
        Schema::create('erp_leave_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('request_id')->constrained('erp_leave_requests')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedTinyInteger('halves');

            $table->unique(['request_id', 'day']);
            $table->index(['company_id', 'day']);
            $table->index(['company_id', 'user_id', 'day']);
        });

        Schema::create('erp_attendance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // The company's own day on which they came in.
            $table->date('day');
            $table->timestamp('in_at');
            $table->timestamp('out_at')->nullable();
            // Set while they're in, so nobody comes in twice at once.
            $table->unsignedBigInteger('open_user_id')->nullable();
            $table->string('note', 300)->nullable();
            // Who wrote or corrected it, when it wasn't their own clock.
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'open_user_id']);
            $table->index(['company_id', 'user_id', 'day']);
            $table->index(['company_id', 'day']);
        });

        Schema::create('erp_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('currency', 3);
            $table->decimal('amount', 15, 2);
            $table->unsignedTinyInteger('installments')->default(1);
            // The first day of the month of the first installment.
            $table->date('first_due_on');
            $table->string('reason', 500)->nullable();
            $table->string('status', 20);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->date('paid_on')->nullable();
            $table->string('method', 20)->nullable();
            $table->string('reference', 120)->nullable();
            $table->decimal('repaid_total', 15, 2)->default(0);
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'user_id']);
        });

        Schema::create('erp_advance_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advance_id')->constrained('erp_advances')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('repaid_on');
            $table->string('method', 20); // salary, cash, transfer, other
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Companies that already have the ERP get what a new one starts with.
        $companies = DB::table('erp_settings')->join('companies', 'companies.id', '=', 'erp_settings.company_id')
            ->get(['companies.id', 'companies.country', 'companies.locale', 'companies.timezone', 'erp_settings.enabled_at']);

        foreach ($companies as $company) {
            PeopleDefaults::add((int) $company->id, (string) $company->country, (string) $company->locale);

            if ($company->enabled_at !== null) {
                DB::table('erp_settings')->where('company_id', $company->id)
                    ->update(['attendance_from' => now($company->timezone ?: null)->toDateString()]);
            }
        }
    }

    public function down(): void
    {
        foreach (['erp_advance_repayments', 'erp_advances', 'erp_attendance', 'erp_leave_days', 'erp_leave_requests', 'erp_leave_allowances', 'erp_leave_types'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('erp_settings', fn (Blueprint $table) => $table->dropColumn(['attendance_from', 'late_grace_minutes']));
    }
};
