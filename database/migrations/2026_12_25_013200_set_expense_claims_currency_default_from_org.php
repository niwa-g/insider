<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE expense_claims ALTER COLUMN currency SET DEFAULT 'LKR'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE expense_claims ALTER COLUMN currency SET DEFAULT 'USD'");
    }
};
