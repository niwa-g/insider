<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_service_histories', function (Blueprint $table) {
            $table->foreignUlid('invoice_id')->nullable()->after('client_service_id')->constrained('invoices')->nullOnDelete();
            $table->unique(['invoice_id', 'client_service_id']);
        });
    }

    public function down(): void
    {
        Schema::table('client_service_histories', function (Blueprint $table) {
            $table->dropUnique(['invoice_id', 'client_service_id']);
            $table->dropConstrainedForeignId('invoice_id');
        });
    }
};
