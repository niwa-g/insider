<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ClientServiceHistory;
use App\Domains\Identity\Models\Organization;
use App\Support\CurrencyConverter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UpsertClientServiceHistory
{
    /** @param  array<string, mixed>  $data */
    public function handle(ClientService $service, array $data, ?ClientServiceHistory $history = null): ClientServiceHistory
    {
        $organization = Organization::query()->findOrFail($service->organization_id);
        $baseCurrency = strtoupper((string) ($organization->currency ?: CurrencyConverter::LKR));
        $currency = strtoupper((string) ($data['currency'] ?? $service->currency ?: $baseCurrency));
        $rate = $organization->usd_lkr_rate !== null ? (float) $organization->usd_lkr_rate : null;

        try {
            $selling = CurrencyConverter::convert((float) ($data['selling_price'] ?? 0), $currency, $baseCurrency, $rate);
            $cost = CurrencyConverter::convert((float) ($data['cost'] ?? 0), $currency, $baseCurrency, $rate);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'currency' => $e->getMessage(),
            ]);
        }

        $payload = [
            'organization_id' => $service->organization_id,
            'client_service_id' => $service->id,
            'event' => $data['event'],
            'occurred_on' => $data['occurred_on'],
            'period_start' => $data['period_start'] ?? $data['occurred_on'],
            'period_end' => $data['period_end'] ?? null,
            'currency' => $currency,
            'fx_rate' => $selling['fx_rate'],
            'cost' => $data['cost'] ?? 0,
            'cost_base' => $cost['amount'],
            'selling_price' => $data['selling_price'],
            'selling_price_base' => $selling['amount'],
            'notes' => $data['notes'] ?? null,
            'changed_by' => Auth::id(),
        ];

        if ($history === null) {
            return ClientServiceHistory::query()->create($payload);
        }

        $history->update($payload);

        return $history->fresh();
    }
}
