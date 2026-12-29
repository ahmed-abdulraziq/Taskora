<?php

use App\Domain\Erp\Support\PayRules;
use App\Domain\Erp\Support\PeopleDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What was left of payroll: overtime, sick leave paid in steps, what
 * someone gets when they leave, and the wages file for Saudi banks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            // Overtime and end-of-service rules, see PayRules.
            $table->json('pay_rules')->nullable()->after('payroll_deducts_absence');
            // The company as its bank knows it, for the wages file.
            $table->json('wages_file')->nullable()->after('pay_rules');
        });

        Schema::table('erp_leave_types', function (Blueprint $table) {
            // [{days, percent}] of paid leave whose pay goes down with time.
            $table->json('pay_steps')->nullable()->after('paid');
        });

        Schema::table('erp_payslips', function (Blueprint $table) {
            // Hours by kind: day, night, rest.
            $table->json('overtime')->nullable()->after('advance_amount');
        });

        Schema::create('erp_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // The contract they left on: one settlement each.
            $table->foreignId('contract_id')->unique()->constrained('erp_contracts')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('person_name');
            $table->string('job_title', 160)->nullable();
            $table->string('status', 10); // draft, approved, paid
            $table->char('currency', 3);
            $table->string('reason', 20);
            $table->date('service_from');
            $table->date('left_on');
            $table->unsignedInteger('excluded_days')->default(0);
            // What the award is worked out on, and what it came to.
            $table->decimal('wage', 15, 2)->default(0);
            $table->decimal('award', 15, 2)->default(0);
            $table->decimal('leave_days', 6, 2)->default(0);
            $table->decimal('leave_pay', 15, 2)->default(0);
            // Added or taken off by hand: [{kind, label, amount}].
            $table->json('lines')->nullable();
            $table->decimal('advances', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            // How the award was reached: years, and each step's months.
            $table->json('facts')->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('paid_on')->nullable();
            $table->string('method', 20)->nullable();
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'user_id']);
        });

        Schema::table('erp_advance_repayments', function (Blueprint $table) {
            // The settlement that took it, which is the only way to undo it.
            $table->foreignId('settlement_id')->nullable()->after('payslip_id')->constrained('erp_settlements')->nullOnDelete();
        });

        foreach (DB::table('erp_settings')->whereNotNull('payroll_country')->get(['company_id', 'payroll_country']) as $row) {
            DB::table('erp_settings')->where('company_id', $row->company_id)->update(['pay_rules' => json_encode(PayRules::defaults($row->payroll_country))]);
        }

        // The sick leave Saudi companies started with, where nobody changed it.
        DB::table('erp_leave_types')
            ->whereIn('company_id', DB::table('erp_settings')->where('payroll_country', 'SA')->pluck('company_id'))
            ->whereIn('name', [__('erp.leave_types.sick', locale: 'ar'), __('erp.leave_types.sick', locale: 'en')])
            ->where('paid', true)->whereNull('yearly_days')->whereNull('parent_id')->where('counts_weekends', false)
            ->update(['pay_steps' => json_encode(PeopleDefaults::SAUDI_SICK), 'counts_weekends' => true]);
    }

    public function down(): void
    {
        Schema::table('erp_advance_repayments', fn (Blueprint $table) => $table->dropConstrainedForeignId('settlement_id'));
        Schema::dropIfExists('erp_settlements');
        Schema::table('erp_payslips', fn (Blueprint $table) => $table->dropColumn('overtime'));
        Schema::table('erp_leave_types', fn (Blueprint $table) => $table->dropColumn('pay_steps'));
        Schema::table('erp_settings', fn (Blueprint $table) => $table->dropColumn(['pay_rules', 'wages_file']));
    }
};
