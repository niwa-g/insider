<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Enums\BillingType;
use App\Domains\Catalog\Models\ClientService;
use App\Domains\Finance\Actions\SyncRenewalFromClientService;
use App\Domains\Finance\Models\Vendor;
use App\Domains\Identity\Models\Organization;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use App\Support\CurrencyConverter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UpsertClientService
{
    public function __construct(
        private AuditLogger $auditLogger,
        private SyncRenewalFromClientService $syncRenewal,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?ClientService $service, array $data): ClientService
    {
        return DB::transaction(function () use ($service, $data) {
            $organizationId = $data['organization_id'] ?? $service?->organization_id;
            $organization = Organization::query()->findOrFail($organizationId);
            $baseCurrency = strtoupper((string) ($organization->currency ?: CurrencyConverter::LKR));
            $currency = strtoupper((string) ($data['currency'] ?? $baseCurrency));
            $rate = $organization->usd_lkr_rate !== null ? (float) $organization->usd_lkr_rate : null;

            try {
                $selling = CurrencyConverter::convert((float) ($data['selling_price'] ?? 0), $currency, $baseCurrency, $rate);
                $cost = CurrencyConverter::convert((float) ($data['cost'] ?? 0), $currency, $baseCurrency, $rate);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages([
                    'currency' => $e->getMessage(),
                ]);
            }

            $data['currency'] = $currency;
            $data['fx_rate'] = $selling['fx_rate'];
            $data['selling_price_base'] = $selling['amount'];
            $data['cost_base'] = $cost['amount'];
            $data['recurring_revenue'] = in_array(
                $data['billing_type'] ?? null,
                [BillingType::Recurring, BillingType::Recurring->value],
                true
            ) ? $selling['amount'] : 0;

            if (! empty($data['vendor_id'])) {
                $vendorName = Vendor::query()->whereKey($data['vendor_id'])->value('name');
                if ($vendorName) {
                    $data['provider'] = $vendorName;
                }
            }

            if ($service === null) {
                $service = ClientService::query()->create($data);
                $this->auditLogger->log('client_service.created', $service, null, $service->toArray());
                ActivityHelper::log('Client service created', $service, ['name' => $service->name]);
            } else {
                $old = $service->toArray();
                $service->update($data);
                $this->auditLogger->log('client_service.updated', $service, $old, $service->fresh()->toArray());
                ActivityHelper::log('Client service updated', $service);
            }

            $this->syncRenewal->handle($service->fresh());

            return $service->fresh(['client', 'serviceType', 'accountManager', 'technicalOwner', 'vendor']);
        });
    }
}
