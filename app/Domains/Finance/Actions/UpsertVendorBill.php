<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Finance\Enums\BillLineAllocation;
use App\Domains\Finance\Enums\VendorBillStatus;
use App\Domains\Finance\Models\VendorBill;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UpsertVendorBill
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostVendorBillCosts $postVendorBillCosts,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function handle(?VendorBill $bill, array $data): VendorBill
    {
        return DB::transaction(function () use ($bill, $data) {
            $lines = $data['lines'] ?? [];
            unset($data['lines']);

            if ($lines === [] && isset($data['amount'], $data['description'])) {
                $lines = [[
                    'description' => $data['description'],
                    'amount' => $data['amount'],
                    'client_id' => $data['client_id'] ?? null,
                    'client_service_id' => $data['client_service_id'] ?? null,
                    'allocation' => ! empty($data['client_service_id'])
                        ? BillLineAllocation::Service->value
                        : BillLineAllocation::Unallocated->value,
                    'category' => $data['category'] ?? null,
                ]];
            }

            if ($lines === []) {
                throw new InvalidArgumentException('Add at least one bill line.');
            }

            $normalized = $this->normalizeLines($lines);
            $data['amount'] = round(array_sum(array_column($normalized, 'amount')), 2);
            $data['description'] = $data['description'] ?? $normalized[0]['description'];
            $data['client_id'] = $data['client_id'] ?? $normalized[0]['client_id'];
            $data['client_service_id'] = $data['client_service_id'] ?? $normalized[0]['client_service_id'];

            if ($bill === null) {
                $data['number'] = $data['number'] ?? $this->nextNumber($data['organization_id']);
                $data['status'] = $data['status'] ?? VendorBillStatus::Open->value;
                $data['currency'] = $data['currency'] ?? 'LKR';
                $bill = VendorBill::query()->create($data);
                $this->syncLines($bill, $normalized);
                $this->postVendorBillCosts->handle($bill->fresh(['lines', 'vendor']));
                $this->auditLogger->log('vendor_bill.created', $bill, null, $bill->toArray());
                ActivityHelper::log('Vendor bill created', $bill);

                return $bill->fresh(['lines']);
            }

            if (in_array($bill->status, [VendorBillStatus::Paid, VendorBillStatus::Void], true)) {
                throw new InvalidArgumentException('Paid or void bills cannot be edited.');
            }

            $old = $bill->toArray();
            $bill->update($data);
            $this->syncLines($bill, $normalized);
            $this->auditLogger->log('vendor_bill.updated', $bill, $old, $bill->fresh()->toArray());
            ActivityHelper::log('Vendor bill updated', $bill);

            return $bill->fresh(['lines']);
        });
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function normalizeLines(array $lines): array
    {
        $normalized = [];

        foreach (array_values($lines) as $index => $line) {
            $amount = round((float) ($line['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('Each bill line needs an amount greater than zero.');
            }

            $serviceId = $line['client_service_id'] ?? null;
            $clientId = $line['client_id'] ?? null;
            if ($serviceId) {
                $service = ClientService::query()->find($serviceId);
                $clientId = $service?->client_id ?? $clientId;
            }

            $allocation = $line['allocation'] ?? ($serviceId
                ? BillLineAllocation::Service->value
                : BillLineAllocation::Unallocated->value);

            $normalized[] = [
                'client_id' => $clientId ?: null,
                'client_service_id' => $serviceId ?: null,
                'description' => $line['description'],
                'amount' => $amount,
                'category' => $line['category'] ?? null,
                'allocation' => $allocation,
                'sort_order' => $index,
            ];
        }

        return $normalized;
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function syncLines(VendorBill $bill, array $lines): void
    {
        $bill->lines()->delete();

        foreach ($lines as $line) {
            $bill->lines()->create([
                ...$line,
                'organization_id' => $bill->organization_id,
            ]);
        }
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
