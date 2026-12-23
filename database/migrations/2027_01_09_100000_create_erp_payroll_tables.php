<?php

use App\Domain\Erp\Support\PayrollDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ERP's contracts and payroll: what each person is paid, the dated
 * insurance and tax rates, and each month's payslips.
 *
 * Someone who leaves Taskora keeps their contracts and payslips here under
 * their name, since they are the company's records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            // Whose insurance and tax rules it follows; null for none.
            $table->char('payroll_country', 2)->nullable()->after('late_grace_minutes');
            // What a day is worth: a 30th of the month, or by its own days.
            $table->string('payroll_day_basis', 10)->default('30')->after('payroll_country');
            $table->boolean('payroll_deducts_absence')->default(true)->after('payroll_day_basis');
            // The accountant who checked the rates, until one changes.
            $table->string('rates_reviewer', 120)->nullable()->after('payroll_deducts_absence');
            $table->timestamp('rates_reviewed_at')->nullable()->after('rates_reviewer');
        });

        Schema::create('erp_payroll_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('scheme', 20);
            $table->date('effective_from');
            $table->json('data');
            $table->timestamps();

            $table->unique(['company_id', 'scheme', 'effective_from']);
        });

        Schema::create('erp_employee_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Encrypted, so text.
            $table->text('id_number')->nullable();
            $table->date('id_expires_on')->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->text('iban')->nullable();
            $table->timestamp('id_reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id']);
        });

        Schema::create('erp_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('person_name');
            $table->string('kind', 10); // open, fixed
            $table->string('job_title', 160)->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->date('probation_ends_on')->nullable();
            $table->char('currency', 3);
            // A month's pay, in its parts.
            $table->decimal('basic', 15, 2);
            $table->decimal('housing', 15, 2)->default(0);
            $table->decimal('transport', 15, 2)->default(0);
            $table->decimal('other', 15, 2)->default(0);
            $table->string('insurance', 20)->nullable();
            // Where the wage registered with the authority isn't worked out.
            $table->decimal('insurance_wage', 15, 2)->nullable();
            $table->boolean('taxed')->default(false);
            $table->string('note', 1000)->nullable();
            // Ended by someone, and not by its own date.
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->timestamp('end_reminded_at')->nullable();
            $table->timestamp('probation_reminded_at')->nullable();
            // The signed copy.
            $table->string('file_disk', 40)->nullable();
            $table->string('file_path')->nullable();
            $table->string('file_name')->nullable();
            $table->string('file_mime', 120)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'starts_on']);
            $table->index(['company_id', 'ends_on']);
        });

        Schema::create('erp_payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('month'); // its first day
            $table->string('status', 10); // draft, approved, paid
            $table->char('currency', 3);
            $table->decimal('gross', 15, 2)->default(0);
            $table->decimal('deductions', 15, 2)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            $table->decimal('employer', 15, 2)->default(0);
            // The last day whose attendance it knows.
            $table->date('counted_to')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('method', 20)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'month']);
        });

        Schema::create('erp_payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_id')->constrained('erp_payrolls')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('person_name');
            $table->string('job_title', 160)->nullable();
            $table->decimal('gross', 15, 2)->default(0);
            $table->decimal('deductions', 15, 2)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            $table->decimal('employer', 15, 2)->default(0);
            // Null: what the schedule says. 0 puts it off.
            $table->decimal('advance_amount', 15, 2)->nullable();
            // What the lines came from: days, wages, absences.
            $table->json('facts')->nullable();
            $table->timestamps();

            $table->unique(['payroll_id', 'user_id']);
            $table->index(['company_id', 'user_id']);
        });

        Schema::create('erp_payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payslip_id')->constrained('erp_payslips')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('label', 160)->nullable();
            $table->decimal('amount', 15, 2);
            $table->foreignId('advance_id')->nullable()->constrained('erp_advances')->nullOnDelete();
            $table->timestamps();

            $table->index(['payslip_id', 'id']);
        });

        Schema::table('erp_advance_repayments', function (Blueprint $table) {
            // The payslip that took it, which is the only way to undo it.
            $table->foreignId('payslip_id')->nullable()->after('advance_id')->constrained('erp_payslips')->nullOnDelete();
        });

        foreach (DB::table('erp_settings')->join('companies', 'companies.id', '=', 'erp_settings.company_id')->get(['companies.id', 'companies.country']) as $company) {
            PayrollDefaults::add((int) $company->id, (string) $company->country);
        }
    }

    public function down(): void
    {
        Schema::table('erp_advance_repayments', fn (Blueprint $table) => $table->dropConstrainedForeignId('payslip_id'));

        foreach (['erp_payslip_lines', 'erp_payslips', 'erp_payrolls', 'erp_contracts', 'erp_employee_files', 'erp_payroll_rates'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('erp_settings', fn (Blueprint $table) => $table->dropColumn([
            'payroll_country', 'payroll_day_basis', 'payroll_deducts_absence', 'rates_reviewer', 'rates_reviewed_at',
        ]));
    }
};
