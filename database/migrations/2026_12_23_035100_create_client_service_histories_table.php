<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_service_histories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignUlid('client_service_id')->constrained('client_services')->cascadeOnDelete();
            $table->string('event');
            $table->date('occurred_on');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->char('currency', 3)->default('LKR');
            $table->decimal('fx_rate', 12, 6)->nullable();
            $table->decimal('cost', 12, 2)->default(0);
            $table->decimal('cost_base', 12, 2)->default(0);
            $table->decimal('selling_price', 12, 2)->default(0);
            $table->decimal('selling_price_base', 12, 2)->default(0);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['client_service_id', 'occurred_on']);
            $table->index(['organization_id', 'occurred_on']);
        });

        $now = now();

        DB::table('client_services')
            ->orderBy('id')
            ->chunk(100, function ($services) use ($now) {
                $rows = [];

                foreach ($services as $service) {
                    $start = $service->start_date ?: substr((string) $service->created_at, 0, 10);
                    $periodEnd = null;
                    if ($service->renewal_date) {
                        $periodEnd = date('Y-m-d', strtotime($service->renewal_date.' -1 day'));
                    }

                    $rows[] = [
                        'id' => (string) Str::ulid(),
                        'organization_id' => $service->organization_id,
                        'client_service_id' => $service->id,
                        'event' => 'assigned',
                        'occurred_on' => $start,
                        'period_start' => $start,
                        'period_end' => $periodEnd,
                        'currency' => $service->currency ?: 'LKR',
                        'fx_rate' => $service->fx_rate,
                        'cost' => $service->cost,
                        'cost_base' => $service->cost_base ?? $service->cost,
                        'selling_price' => $service->selling_price,
                        'selling_price_base' => $service->selling_price_base ?? $service->selling_price,
                        'changed_by' => null,
                        'notes' => 'Backfilled from current service fee',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($rows !== []) {
                    DB::table('client_service_histories')->insert($rows);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_service_histories');
    }
};
