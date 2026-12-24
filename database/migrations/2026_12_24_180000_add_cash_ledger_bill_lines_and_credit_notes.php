<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('money_accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('type')->default('bank');
            $table->char('currency', 3)->default('LKR');
            $table->string('bank_name')->nullable();
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('branch')->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->date('opening_on');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'type']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('money_account_id')->constrained('money_accounts')->cascadeOnDelete();
            $table->date('occurred_on');
            $table->string('direction');
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('LKR');
            $table->string('description');
            $table->string('source_type')->nullable();
            $table->ulid('source_id')->nullable();
            $table->foreignUlid('counterpart_account_id')->nullable()->constrained('money_accounts')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['money_account_id', 'occurred_on']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('vendor_bill_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('vendor_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('client_service_id')->nullable()->constrained('client_services')->nullOnDelete();
            $table->string('description');
            $table->decimal('amount', 12, 2);
            $table->string('category')->nullable();
            $table->string('allocation')->default('unallocated');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['vendor_bill_id', 'sort_order']);
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('number');
            $table->string('status')->default('applied');
            $table->foreignUlid('client_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('vendor_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('financial_entry_id')->nullable()->constrained('financial_entries')->nullOnDelete();
            $table->foreignUlid('money_account_id')->nullable()->constrained('money_accounts')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('LKR');
            $table->date('issue_date');
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'number']);
            $table->index(['organization_id', 'kind', 'status']);
        });

        Schema::create('reimbursement_payables', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('money_account_id')->nullable()->constrained('money_accounts')->nullOnDelete();
            $table->foreignUlid('vendor_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUlid('vendor_bill_payment_id')->nullable()->constrained('vendor_bill_payments')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3)->default('LKR');
            $table->string('status')->default('open');
            $table->date('incurred_on');
            $table->date('settled_on')->nullable();
            $table->foreignUlid('settled_from_account_id')->nullable()->constrained('money_accounts')->nullOnDelete();
            $table->string('description');
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->foreignUlid('money_account_id')->nullable()->after('invoice_id')->constrained('money_accounts')->nullOnDelete();
        });

        Schema::table('vendor_bill_payments', function (Blueprint $table) {
            $table->foreignUlid('money_account_id')->nullable()->after('vendor_bill_id')->constrained('money_accounts')->nullOnDelete();
        });

        Schema::table('expense_claims', function (Blueprint $table) {
            $table->foreignUlid('paid_from_account_id')->nullable()->after('financial_entry_id')->constrained('money_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('expense_claims', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_from_account_id');
        });
        Schema::table('vendor_bill_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('money_account_id');
        });
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('money_account_id');
        });
        Schema::dropIfExists('reimbursement_payables');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('vendor_bill_lines');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('money_accounts');
    }
};
