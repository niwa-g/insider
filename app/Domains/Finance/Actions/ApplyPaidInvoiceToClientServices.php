<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Catalog\Actions\RecordClientServiceHistory;
use App\Domains\Catalog\Enums\BillingCycle;
use App\Domains\Catalog\Enums\BillingType;
use App\Domains\Catalog\Enums\ClientServiceStatus;
use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ClientServiceHistory;
use App\Domains\Finance\Enums\InvoiceStatus;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\InvoiceLine;
use App\Domains\Finance\Models\Renewal;
use App\Domains\Finance\Models\RenewalEvent;
use App\Domains\Identity\Models\Organization;
use App\Support\CurrencyConverter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApplyPaidInvoiceToClientServices
{
    public function __construct(
        private RecordClientServiceHistory $recordHistory,
        private SyncRenewalFromClientService $syncRenewal,
    ) {}

    public function handle(Invoice $invoice): void
    {
        if ($invoice->status !== InvoiceStatus::Paid) {
            return;
        }

        DB::transaction(function () use ($invoice) {
            $invoice->loadMissing('lines');
            $organization = Organization::query()->find($invoice->organization_id);
            $invoiceCurrency = strtoupper((string) ($invoice->currency ?: $organization?->currency ?: 'LKR'));
            $paidOn = ($invoice->paid_at ?? now())->toDateString();

            $lines = $invoice->lines
                ->filter(fn (InvoiceLine $line) => filled($line->client_service_id))
                ->unique('client_service_id');

            foreach ($lines as $line) {
                $alreadyApplied = ClientServiceHistory::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('client_service_id', $line->client_service_id)
                    ->exists();

                if ($alreadyApplied) {
                    continue;
                }

                $service = ClientService::query()->find($line->client_service_id);
                if (! $service || $service->client_id !== $invoice->client_id) {
                    continue;
                }

                $this->applyLine($invoice, $line, $service, $organization, $invoiceCurrency, $paidOn);
            }
        });
    }

    private function applyLine(
        Invoice $invoice,
        InvoiceLine $line,
        ClientService $service,
        ?Organization $organization,
        string $invoiceCurrency,
        string $paidOn,
    ): void {
        $serviceCurrency = strtoupper((string) ($service->currency ?: $invoiceCurrency));
        $billedPrice = $this->linePriceInServiceCurrency(
            (float) $line->unit_price,
            $invoiceCurrency,
            $serviceCurrency,
            $organization,
        );

        $notes = 'Paid invoice '.$invoice->number;
        $recurring = $service->billing_type === BillingType::Recurring && $service->renewal_date;
        $alreadyRenewed = $recurring && $this->cycleAlreadyRenewed($service);
        $historical = $this->isHistoricalInvoice($service, $paidOn);

        if (! $historical && ! $alreadyRenewed && $billedPrice !== null && round($billedPrice, 2) !== round((float) $service->selling_price, 2)) {
            $this->updateServiceFee($service, $billedPrice, $organization);
            $service = $service->fresh() ?? $service;
        }

        if ($recurring && ! $alreadyRenewed && ! $historical) {
            $previousRenewal = $service->renewal_date?->toDateString();
            $nextDate = $this->nextRenewalDate($service);
            $service->update([
                'renewal_date' => $nextDate,
                'status' => ClientServiceStatus::Active,
            ]);
            $service = $service->fresh() ?? $service;
            $renewal = $this->syncRenewal->handle($service);

            if ($renewal instanceof Renewal) {
                RenewalEvent::query()->create([
                    'renewal_id' => $renewal->id,
                    'user_id' => Auth::id(),
                    'event' => 'renewed',
                    'notes' => $notes,
                    'created_at' => now(),
                ]);
            }

            $this->recordHistory->handle(
                $service,
                'renewed',
                $paidOn,
                $previousRenewal ?? $service->start_date?->toDateString(),
                $this->recordHistory->periodEndBefore($nextDate),
                $notes,
                $invoice->id,
            );

            return;
        }

        $this->recordHistory->handle(
            $service,
            'invoiced',
            $paidOn,
            $service->start_date?->toDateString(),
            $paidOn,
            $notes,
            $invoice->id,
        );
    }

    private function updateServiceFee(ClientService $service, float $sellingPrice, ?Organization $organization): void
    {
        $baseCurrency = strtoupper((string) ($organization?->currency ?: CurrencyConverter::LKR));
        $currency = strtoupper((string) ($service->currency ?: $baseCurrency));
        $rate = $organization?->usd_lkr_rate !== null ? (float) $organization->usd_lkr_rate : null;

        try {
            $selling = CurrencyConverter::convert($sellingPrice, $currency, $baseCurrency, $rate);
        } catch (InvalidArgumentException) {
            $selling = ['amount' => $sellingPrice, 'fx_rate' => (float) ($service->fx_rate ?: 1)];
        }

        $service->update([
            'selling_price' => round($sellingPrice, 2),
            'selling_price_base' => $selling['amount'],
            'fx_rate' => $selling['fx_rate'],
            'recurring_revenue' => $service->billing_type === BillingType::Recurring ? $selling['amount'] : 0,
        ]);
    }

    private function linePriceInServiceCurrency(
        float $unitPrice,
        string $invoiceCurrency,
        string $serviceCurrency,
        ?Organization $organization,
    ): ?float {
        if ($invoiceCurrency === $serviceCurrency) {
            return round($unitPrice, 2);
        }

        $rate = $organization?->usd_lkr_rate !== null ? (float) $organization->usd_lkr_rate : null;

        try {
            return CurrencyConverter::convert($unitPrice, $invoiceCurrency, $serviceCurrency, $rate)['amount'];
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function isHistoricalInvoice(ClientService $service, string $paidOn): bool
    {
        return ClientServiceHistory::query()
            ->where('client_service_id', $service->id)
            ->where(function ($query) use ($paidOn) {
                $query->whereDate('occurred_on', '>', $paidOn)
                    ->orWhereDate('period_start', '>', $paidOn);
            })
            ->exists();
    }

    private function cycleAlreadyRenewed(ClientService $service): bool
    {
        $renewalDate = $service->renewal_date?->toDateString();
        if (! $renewalDate) {
            return false;
        }

        return ClientServiceHistory::query()
            ->where('client_service_id', $service->id)
            ->where('event', 'renewed')
            ->whereDate('period_end', $this->recordHistory->periodEndBefore($renewalDate))
            ->exists();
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
