<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('fee_type')->default('flat')->after('tax_amount');
            $table->decimal('fee_value', 12, 2)->default(0)->after('fee_type');
            $table->decimal('fee_amount', 12, 2)->default(0)->after('fee_value');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['fee_type', 'fee_value', 'fee_amount']);
        });
    }
};
