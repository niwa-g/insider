<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->decimal('usd_lkr_rate', 12, 6)->nullable()->after('currency');
        });

        Schema::table('service_types', function (Blueprint $table) {
            $table->char('default_currency', 3)->default('LKR')->after('default_selling_price');
        });

        Schema::table('client_services', function (Blueprint $table) {
            $table->char('currency', 3)->default('LKR')->after('billing_cycle');
            $table->decimal('fx_rate', 12, 6)->default(1)->after('currency');
            $table->decimal('cost_base', 12, 2)->default(0)->after('cost');
            $table->decimal('selling_price_base', 12, 2)->default(0)->after('selling_price');
        });

        DB::statement("
            UPDATE service_types
            SET default_currency = COALESCE(
                (SELECT currency FROM organizations WHERE organizations.id = service_types.organization_id),
                'LKR'
            )
        ");

        DB::statement("
            UPDATE client_services
            SET currency = COALESCE(
                    (SELECT currency FROM organizations WHERE organizations.id = client_services.organization_id),
                    'LKR'
                ),
                fx_rate = 1,
                cost_base = cost,
                selling_price_base = selling_price
        ");
    }

    public function down(): void
    {
        Schema::table('client_services', function (Blueprint $table) {
            $table->dropColumn(['currency', 'fx_rate', 'cost_base', 'selling_price_base']);
        });

        Schema::table('service_types', function (Blueprint $table) {
            $table->dropColumn('default_currency');
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('usd_lkr_rate');
        });
    }
};
