<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The ERP section, first release: its settings per company, the catalogue,
 * hourly rates, quotes and statements of dues with their lines, the time
 * they bill, recorded payments, and expenses.
 *
 * Money is decimal(15,2) next to a currency, never a float. A document's
 * type leaves room for tax invoices, which come with the tax authority
 * integrations later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            // Off keeps everything; it only hides the section.
            $table->timestamp('enabled_at')->nullable();
            $table->char('currency', 3);
            $table->boolean('tax_registered')->default(false);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->unsignedSmallInteger('payment_days')->default(30);
            $table->unsignedSmallInteger('quote_valid_days')->default(30);
            $table->text('terms')->nullable();
            // Registered name, tax number, commercial registration, address.
            $table->json('legal')->nullable();
            $table->boolean('leads_see_profit')->default(false);
            // Nothing dated on or before this day can be added or changed.
            $table->date('locked_until')->nullable();
            $table->timestamps();
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->json('legal')->nullable()->after('notes');
            $table->unsignedSmallInteger('payment_days')->nullable()->after('legal');
        });

        Schema::create('erp_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // service, product
            $table->string('name', 160);
            $table->string('sku', 60)->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('price', 15, 2)->default(0);
            // Null: the company's own rate.
            $table->decimal('tax_rate', 5, 2)->nullable();
            $table->text('description')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'archived_at']);
        });

        Schema::create('erp_bill_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // One of the three, or none for the company's default rate.
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('hourly_rate', 15, 2);
            $table->timestamps();

            $table->unique(['company_id', 'project_id', 'client_id', 'user_id'], 'erp_bill_rates_target_unique');
        });

        Schema::create('erp_cost_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('hourly_cost', 15, 2);
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'effective_from']);
        });

        Schema::create('erp_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);   // quote, statement
            $table->string('status', 20);
            // Given when it is issued, so deleted drafts leave no gap.
            $table->unsignedInteger('sequence')->nullable();
            $table->string('number', 30)->nullable();
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('erp_documents')->nullOnDelete();
            $table->string('title', 200)->nullable();
            $table->char('language', 2)->default('ar');
            $table->char('currency', 3);
            $table->date('issued_on')->nullable();
            // A statement's due date, or the last day a quote is good for.
            $table->date('due_on')->nullable();
            $table->date('period_from')->nullable();
            $table->date('period_to')->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('net_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->json('tax_breakdown')->nullable();
            // Both sides as they were on the day it was issued.
            $table->json('seller')->nullable();
            $table->json('buyer')->nullable();
            $table->text('notes')->nullable();
            $table->text('terms')->nullable();
            // The client's link: the hash finds it, the encrypted copy lets
            // the company show the link again.
            $table->string('token_hash', 64)->nullable()->unique();
            $table->text('token')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('response_name', 120)->nullable();
            $table->string('response_note', 1000)->nullable();
            $table->string('response_ip', 45)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'type', 'sequence']);
            $table->index(['company_id', 'type', 'status', 'issued_on']);
            $table->index(['company_id', 'client_id']);
        });

        Schema::create('erp_document_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('erp_documents')->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10); // item, hours, expense
            $table->foreignId('item_id')->nullable()->constrained('erp_items')->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 1000);
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 12, 4);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('net', 15, 2);
            $table->timestamps();

            $table->index(['document_id', 'position']);
        });

        Schema::create('erp_billed_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('erp_documents')->cascadeOnDelete();
            $table->foreignId('line_id')->constrained('erp_document_lines')->cascadeOnDelete();
            // Unique, so no hour is ever billed twice.
            $table->foreignId('time_entry_id')->unique()->constrained()->cascadeOnDelete();
        });

        Schema::create('erp_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_id')->constrained('erp_documents')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'paid_on']);
        });

        Schema::create('erp_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 30);
            $table->string('vendor', 160)->nullable();
            $table->string('description', 1000)->nullable();
            $table->char('currency', 3);
            // Tax included; tax_amount is the part of it that is tax.
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->date('spent_on');
            $table->boolean('billable')->default(false);
            $table->boolean('reimbursable')->default(true);
            $table->string('status', 20);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('reimbursed_at')->nullable();
            $table->string('receipt_disk', 40)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->string('receipt_mime', 120)->nullable();
            $table->unsignedBigInteger('receipt_size')->nullable();
            // The statement line that charged it to the client.
            $table->foreignId('line_id')->nullable()->constrained('erp_document_lines')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'status', 'spent_on']);
            $table->index(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['erp_expenses', 'erp_payments', 'erp_billed_entries', 'erp_document_lines', 'erp_documents', 'erp_cost_rates', 'erp_bill_rates', 'erp_items'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn(['legal', 'payment_days']));
        Schema::dropIfExists('erp_settings');
    }
};
