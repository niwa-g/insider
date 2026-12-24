<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\BillLineAllocation;
use App\Domains\Finance\Enums\FinancialEntryCategory;
use App\Domains\Finance\Enums\FinancialEntryStatus;
use App\Domains\Finance\Enums\FinancialEntryType;
use App\Domains\Finance\Models\FinancialEntry;
use App\Domains\Finance\Models\VendorBill;
use Illuminate\Support\Facades\Auth;

class PostVendorBillCosts
{
    public function handle(VendorBill $bill): void
    {
        $bill->loadMissing(['lines', 'vendor']);

        foreach ($bill->lines as $line) {
            $exists = FinancialEntry::query()
                ->where('vendor_bill_id', $bill->id)
                ->where('description', $this->description($bill, $line->description))
                ->where('status', FinancialEntryStatus::Posted)
                ->whereNull('void_of_id')
                ->exists();

            if ($exists) {
                continue;
            }

            FinancialEntry::query()->create([
                'organization_id' => $bill->organization_id,
                'client_id' => $line->client_id,
                'client_service_id' => $line->client_service_id,
                'entry_type' => FinancialEntryType::Cost,
                'category' => $line->category ?: FinancialEntryCategory::Vendor->value,
                'vendor' => $bill->vendor?->name,
                'vendor_id' => $bill->vendor_id,
                'vendor_bill_id' => $bill->id,
                'description' => $this->description($bill, $line->description),
                'amount' => $line->amount,
                'currency' => $bill->currency,
                'occurred_on' => $bill->issue_date?->toDateString() ?? now()->toDateString(),
                'status' => FinancialEntryStatus::Posted,
                'created_by' => Auth::id(),
                'notes' => $line->allocation === BillLineAllocation::Service
                    ? 'Allocated vendor bill line.'
                    : 'Vendor bill line.',
            ]);
        }
    }

    private function description(VendorBill $bill, string $lineDescription): string
    {
        return "{$bill->number}: {$lineDescription}";
    }
}
