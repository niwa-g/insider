<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ClientServiceHistory;
use Illuminate\Support\Facades\Auth;

class RecordClientServiceHistory
{
    public function handle(
        ClientService $service,
        string $event,
        ?string $occurredOn = null,
        ?string $periodStart = null,
        ?string $periodEnd = null,
        ?string $notes = null,
        ?string $invoiceId = null,
    ): ClientServiceHistory {
        return ClientServiceHistory::query()->create([
            'organization_id' => $service->organization_id,
            'client_service_id' => $service->id,
            'invoice_id' => $invoiceId,
            'event' => $event,
            'occurred_on' => $occurredOn ?? now()->toDateString(),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'currency' => $service->currency ?: 'LKR',
            'fx_rate' => $service->fx_rate,
            'cost' => $service->cost,
            'cost_base' => $service->cost_base ?: $service->cost,
            'selling_price' => $service->selling_price,
            'selling_price_base' => $service->selling_price_base ?: $service->selling_price,
            'changed_by' => Auth::id(),
            'notes' => $notes,
        ]);
    }

    public function periodEndBefore(?string $renewalDate): ?string
    {
        if (! $renewalDate) {
            return null;
        }

        return \Carbon\Carbon::parse($renewalDate)->subDay()->toDateString();
    }

    public function feeChanged(ClientService $service, array $old): bool
    {
        return (float) ($old['selling_price'] ?? 0) !== (float) $service->selling_price
            || (float) ($old['cost'] ?? 0) !== (float) $service->cost
            || strtoupper((string) ($old['currency'] ?? '')) !== strtoupper((string) $service->currency);
    }
}
