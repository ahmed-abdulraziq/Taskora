<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchasing and stock, for companies that sell products. Off until a
 * company turns it on in its ERP settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_settings', function (Blueprint $table) {
            $table->boolean('uses_stock')->default(false)->after('leads_see_profit');
        });

        Schema::table('erp_items', function (Blueprint $table) {
            $table->boolean('tracks_stock')->default(false)->after('description');
            // What the movements add up to, kept so lists don't add them.
            $table->decimal('on_hand', 14, 4)->default(0)->after('tracks_stock');
            $table->decimal('stock_value', 16, 2)->default(0)->after('on_hand');
            // The average cost of one, kept after the last one is sold.
            $table->decimal('unit_cost', 16, 4)->nullable()->after('stock_value');
            // Shown as running low from this quantity down.
            $table->decimal('low_at', 14, 4)->nullable()->after('unit_cost');
        });

        Schema::create('erp_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('contact_name', 120)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('tax_number', 30)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('note', 1000)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'name']);
        });

        Schema::create('erp_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('erp_suppliers')->restrictOnDelete();
            $table->string('status', 10); // draft, ordered, received, cancelled
            // Given when it's ordered: PO-00001.
            $table->unsignedInteger('sequence')->nullable();
            $table->string('number', 20)->nullable();
            $table->string('supplier_ref', 60)->nullable();
            $table->char('currency', 3);
            $table->date('ordered_on')->nullable();
            $table->date('expected_on')->nullable();
            // Shipping and customs, spread over what was bought.
            $table->decimal('extra_costs', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->string('note', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'sequence']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('erp_purchase_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained('erp_purchases')->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->string('description', 1000);
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 14, 4);
            $table->decimal('received', 14, 4)->default(0);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('net', 15, 2)->default(0);
            // One of them with its share of the extra costs, and the tax
            // when the company doesn't get it back. Set when ordered.
            $table->decimal('unit_cost', 20, 6)->nullable();
            $table->timestamps();
        });

        Schema::create('erp_purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained('erp_purchases')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->date('paid_on');
            $table->string('method', 20);
            $table->string('reference', 120)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('erp_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('erp_items')->restrictOnDelete();
            $table->string('reason', 12);
            $table->date('day');
            // Both go below zero for what left.
            $table->decimal('quantity', 14, 4);
            $table->decimal('value', 16, 2);
            $table->decimal('on_hand', 14, 4);
            $table->foreignId('document_id')->nullable()->constrained('erp_documents')->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('erp_purchases')->restrictOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'day']);
            $table->index(['item_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['erp_stock_movements', 'erp_purchase_payments', 'erp_purchase_lines', 'erp_purchases', 'erp_suppliers'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('erp_items', fn (Blueprint $table) => $table->dropColumn(['tracks_stock', 'on_hand', 'stock_value', 'unit_cost', 'low_at']));
        Schema::table('erp_settings', fn (Blueprint $table) => $table->dropColumn('uses_stock'));
    }
};
