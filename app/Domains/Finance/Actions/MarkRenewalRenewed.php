<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Catalog\Actions\RecordClientServiceHistory;
use App\Domains\Catalog\Enums\BillingCycle;
use App\Domains\Catalog\Enums\ClientServiceStatus;
use App\Domains\Catalog\Models\ClientService;
use App\Domains\Finance\Enums\RenewalStatus;
use App\Domains\Finance\Models\Renewal;
use App\Domains\Finance\Models\RenewalEvent;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MarkRenewalRenewed
{
    public function __construct(
        private AuditLogger $auditLogger,
        private SyncRenewalFromClientService $syncRenewal,
        private CreateInvoiceFromClientServices $createInvoiceFromClientServices,
        private CreateVendorBillFromClientService $createVendorBillFromClientService,
        private RecordClientServiceHistory $recordHistory,
    ) {}

    /**
     * @return array{
     *     renewal: Renewal,
     *     invoice: ?\App\Domains\Finance\Models\Invoice,
     *     vendor_bill: ?\App\Domains\Finance\Models\VendorBill
     * }
     */
    public function handle(Renewal $renewal, ?string $notes = null, bool $createInvoice = false): array
    {
        return DB::transaction(function () use ($renewal, $notes, $createInvoice) {
            $old = $renewal->toArray();
            $renewable = $renewal->renewable;
            $invoice = null;
            $vendorBill = null;
            $serviceForBilling = $renewable instanceof ClientService ? $renewable : null;

            if ($renewable instanceof ClientService) {
                $previousRenewal = $renewable->renewal_date?->toDateString();
                $nextDate = $this->nextRenewalDate($renewable);
                $renewable->update([
                    'renewal_date' => $nextDate,
                    'status' => ClientServiceStatus::Active,
                ]);
                $freshService = $renewable->fresh();
                $this->syncRenewal->handle($freshService);
                $this->recordHistory->handle(
                    $freshService,
                    'renewed',
                    now()->toDateString(),
                    $previousRenewal ?? $freshService->start_date?->toDateString(),
                    $this->recordHistory->periodEndBefore($nextDate),
                    $notes,
                );
            } else {
                $renewal->update(['status' => RenewalStatus::Renewed]);
            }

            RenewalEvent::query()->create([
                'renewal_id' => $renewal->id,
                'user_id' => Auth::id(),
                'event' => 'renewed',
                'notes' => $notes,
                'created_at' => now(),
            ]);

            if ($serviceForBilling) {
                $serviceForBilling = $serviceForBilling->fresh(['vendor']);
                $vendorBill = $this->createVendorBillFromClientService->handle(
                    $serviceForBilling,
                    $renewal->fresh(),
                );
            }

            if ($createInvoice && $serviceForBilling) {
                $invoice = $this->createInvoiceFromClientServices->handle(
                    $renewal->organization_id,
                    $renewal->client_id,
                    [$serviceForBilling->id],
                    ['notes' => "Renewal invoice for {$renewal->title}"],
                );
            }

            $fresh = $renewal->fresh();
            $this->auditLogger->log('renewal.renewed', $renewal, $old, $fresh?->toArray());
            ActivityHelper::log('Renewal marked as renewed', $renewal, [
                'title' => $renewal->title,
                'invoice_id' => $invoice?->id,
                'vendor_bill_id' => $vendorBill?->id,
            ]);

            return [
                'renewal' => $fresh ?? $renewal,
                'invoice' => $invoice,
                'vendor_bill' => $vendorBill,
            ];
        });
    }

    private function nextRenewalDate(ClientService $service): string
    {
        $from = $service->renewal_date?->copy() ?? now();

        return match ($service->billing_cycle) {
            BillingCycle::Monthly => $from->addMonth()->toDateString(),
            BillingCycle::Quarterly => $from->addMonths(3)->toDateString(),
            BillingCycle::SemiAnnual => $from->addMonths(6)->toDateString(),
            BillingCycle::Yearly => $from->addYear()->toDateString(),
            default => $from->addYear()->toDateString(),
        };
    }
}
