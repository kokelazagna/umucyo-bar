<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super admin step C (D-115): billing records kept by hand. Plan prices (RWF, VAT not applicable), invoices
 * per organization and period with their lines, and payments recorded by a platform admin. No money passes
 * through the app. Invoices and payments are voided, never deleted. Platform records: not tenant-scoped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->decimal('price_monthly', 12, 2)->nullable()->after('max_locations');
            $table->decimal('price_yearly', 12, 2)->nullable()->after('price_monthly');
        });

        Schema::create('platform_invoices', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->string('number', 20)->unique('uq_platform_invoice_number');
            $table->unsignedInteger('organization_id');
            $table->unsignedInteger('plan_id')->nullable();
            $table->enum('period', ['month', 'year'])->nullable();
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('issue_date');
            $table->date('due_date');
            $table->char('currency', 3)->default('RWF');
            $table->decimal('total', 12, 2);
            $table->enum('status', ['issued', 'paid', 'void'])->default('issued');
            $table->string('notes', 255)->nullable();
            $table->unsignedInteger('issued_by');
            $table->unsignedInteger('voided_by')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['organization_id', 'status'], 'idx_platform_invoice_org_status');
            $table->index(['status', 'due_date'], 'idx_platform_invoice_status_due');
            $table->foreign('organization_id', 'fk_platform_invoice_org')->references('id')->on('organizations')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('plan_id', 'fk_platform_invoice_plan')->references('id')->on('plans')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('issued_by', 'fk_platform_invoice_issued_by')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('voided_by', 'fk_platform_invoice_voided_by')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('platform_invoice_lines', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('invoice_id');
            $table->enum('kind', ['plan', 'setup']);
            $table->string('description', 160);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2);
            $table->decimal('amount', 12, 2);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('invoice_id', 'fk_platform_invoice_line_invoice')->references('id')->on('platform_invoices')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('platform_invoice_payments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->increments('id');
            $table->unsignedInteger('invoice_id');
            $table->date('paid_on');
            $table->decimal('amount', 12, 2);
            $table->enum('method', ['cash', 'mobile_money', 'bank', 'card']);
            $table->string('reference', 100)->nullable();
            $table->enum('status', ['recorded', 'void'])->default('recorded');
            $table->unsignedInteger('recorded_by');
            $table->unsignedInteger('voided_by')->nullable();
            $table->dateTime('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrent()->useCurrentOnUpdate();

            $table->index(['invoice_id', 'status'], 'idx_platform_payment_invoice_status');
            $table->index('paid_on', 'idx_platform_payment_paid_on');
            $table->foreign('invoice_id', 'fk_platform_payment_invoice')->references('id')->on('platform_invoices')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('recorded_by', 'fk_platform_payment_recorded_by')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('voided_by', 'fk_platform_payment_voided_by')->references('id')->on('platform_admins')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_invoice_payments');
        Schema::dropIfExists('platform_invoice_lines');
        Schema::dropIfExists('platform_invoices');
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['price_monthly', 'price_yearly']);
        });
    }
};
