<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Finance\Enums\FinancialEntryCategory;
use App\Domains\Finance\Enums\VendorBillStatus;
use App\Domains\Finance\Models\Renewal;
use App\Domains\Finance\Models\VendorBill;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\DB;

class CreateVendorBillFromClientService
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(ClientService $service, ?Renewal $renewal = null): ?VendorBill
    {
        $cost = (float) ($service->cost_base ?: $service->cost);

        if (! $service->vendor_id || $cost <= 0) {
            return null;
        }

        return DB::transaction(function () use ($service, $renewal, $cost) {
            $vendor = $service->vendor;
            $currency = $service->organization?->currency ?: 'LKR';
            $bill = VendorBill::query()->create([
                'organization_id' => $service->organization_id,
                'vendor_id' => $service->vendor_id,
                'client_id' => $service->client_id,
                'client_service_id' => $service->id,
                'renewal_id' => $renewal?->id,
                'number' => $this->nextNumber($service->organization_id),
                'status' => VendorBillStatus::Open,
                'description' => "Vendor cost for {$service->name}",
                'amount' => $cost,
                'currency' => $currency,
                'issue_date' => now()->toDateString(),
                'due_date' => now()->addDays(14)->toDateString(),
                'notes' => $vendor ? "Payable to {$vendor->name}" : null,
            ]);

            $bill->lines()->create([
                'organization_id' => $service->organization_id,
                'client_id' => $service->client_id,
                'client_service_id' => $service->id,
                'description' => "Vendor cost for {$service->name}",
                'amount' => $cost,
                'category' => FinancialEntryCategory::Hosting->value,
                'allocation' => 'service',
                'sort_order' => 0,
            ]);

            app(PostVendorBillCosts::class)->handle($bill->fresh(['lines', 'vendor']));

            $this->auditLogger->log('vendor_bill.created', $bill, null, $bill->toArray());
            ActivityHelper::log('Vendor bill created from service renewal', $bill, [
                'client_service_id' => $service->id,
            ]);

            return $bill;
        });
    }

    private function nextNumber(string $organizationId): string
    {
        $last = VendorBill::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->orderByDesc('number')
            ->value('number');

        $seq = 1;
        if ($last && preg_match('/VB-(\d+)/', $last, $m)) {
            $seq = (int) $m[1] + 1;
        }

        return sprintf('VB-%04d', $seq);
    }
}
