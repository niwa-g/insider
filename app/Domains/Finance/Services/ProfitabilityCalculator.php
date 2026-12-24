<?php

namespace App\Domains\Finance\Services;

use App\Domains\Finance\Enums\FinancialEntryStatus;
use App\Domains\Finance\Enums\FinancialEntryType;
use App\Domains\Finance\Models\FinancialEntry;
use App\Domains\Identity\Models\Organization;
use App\Support\CurrencyConverter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class ProfitabilityCalculator
{
    /** @return array{revenue: float, cost: float, profit: float} */
    public function forOrganization(
        string $organizationId,
        ?string $clientId = null,
        ?string $from = null,
        ?string $to = null,
    ): array {
        $revenue = $this->sumPosted($organizationId, FinancialEntryType::Revenue, $clientId, $from, $to);
        $cost = $this->sumPosted($organizationId, FinancialEntryType::Cost, $clientId, $from, $to);

        return [
            'revenue' => $revenue,
            'cost' => $cost,
            'profit' => $revenue - $cost,
        ];
    }

    public function monthlyBreakdown(
        string $organizationId,
        ?string $clientId = null,
        ?string $from = null,
        ?string $to = null,
    ): Collection {
        $fromDate = $from ? Carbon::parse($from)->startOfMonth() : now()->startOfYear();
        $toDate = $to ? Carbon::parse($to)->endOfMonth() : now()->endOfMonth();
        $organization = $this->organization($organizationId);

        $entries = FinancialEntry::query()
            ->where('organization_id', $organizationId)
            ->where('status', FinancialEntryStatus::Posted)
            ->whereNull('void_of_id')
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->whereBetween('occurred_on', [$fromDate->toDateString(), $toDate->toDateString()])
            ->get(['entry_type', 'amount', 'currency', 'occurred_on']);

        $months = [];
        $cursor = $fromDate->copy();

        while ($cursor <= $toDate) {
            $key = $cursor->format('Y-m');
            $months[$key] = ['month' => $key, 'revenue' => 0.0, 'cost' => 0.0, 'profit' => 0.0];
            $cursor->addMonth();
        }

        foreach ($entries as $entry) {
            $key = $entry->occurred_on->format('Y-m');
            if (! isset($months[$key])) {
                continue;
            }
            $amount = $this->toBase($entry, $organization);
            if ($entry->entry_type === FinancialEntryType::Revenue) {
                $months[$key]['revenue'] += $amount;
            } else {
                $months[$key]['cost'] += $amount;
            }
            $months[$key]['profit'] = $months[$key]['revenue'] - $months[$key]['cost'];
        }

        return collect($months)->values();
    }

    /** @return array<int, array{client_id: string, company_name: string, revenue: float, cost: float, profit: float}> */
    public function byClient(string $organizationId, ?string $from = null, ?string $to = null): array
    {
        $organization = $this->organization($organizationId);
        $entries = FinancialEntry::query()
            ->with('client:id,company_name')
            ->where('organization_id', $organizationId)
            ->where('status', FinancialEntryStatus::Posted)
            ->whereNull('void_of_id')
            ->whereNotNull('client_id')
            ->when($from, fn ($q) => $q->whereDate('occurred_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('occurred_on', '<=', $to))
            ->get(['client_id', 'entry_type', 'amount', 'currency']);

        $grouped = [];
        foreach ($entries as $entry) {
            $id = $entry->client_id;
            if (! isset($grouped[$id])) {
                $grouped[$id] = [
                    'client_id' => $id,
                    'company_name' => $entry->client?->company_name ?? '',
                    'revenue' => 0.0,
                    'cost' => 0.0,
                    'profit' => 0.0,
                ];
            }
            $amount = $this->toBase($entry, $organization);
            if ($entry->entry_type === FinancialEntryType::Revenue) {
                $grouped[$id]['revenue'] += $amount;
            } else {
                $grouped[$id]['cost'] += $amount;
            }
            $grouped[$id]['profit'] = $grouped[$id]['revenue'] - $grouped[$id]['cost'];
        }

        return array_values($grouped);
    }

    /** @return array<int, array{vendor_id: string|null, vendor_name: string, cost: float}> */
    public function byVendor(string $organizationId, ?string $from = null, ?string $to = null): array
    {
        $organization = $this->organization($organizationId);
        $entries = FinancialEntry::query()
            ->where('organization_id', $organizationId)
            ->where('entry_type', FinancialEntryType::Cost)
            ->where('status', FinancialEntryStatus::Posted)
            ->whereNull('void_of_id')
            ->when($from, fn ($q) => $q->whereDate('occurred_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('occurred_on', '<=', $to))
            ->get(['vendor_id', 'vendor', 'amount', 'currency']);

        $grouped = [];
        foreach ($entries as $entry) {
            $key = ($entry->vendor_id ?: '').'|'.($entry->vendor ?: 'Unassigned');
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'vendor_id' => $entry->vendor_id,
                    'vendor_name' => $entry->vendor ?: 'Unassigned',
                    'cost' => 0.0,
                ];
            }
            $grouped[$key]['cost'] += $this->toBase($entry, $organization);
        }

        usort($grouped, fn ($a, $b) => $b['cost'] <=> $a['cost']);

        return array_values($grouped);
    }

    /** @return array<int, array{client_service_id: string|null, service_name: string, cost: float}> */
    public function byService(string $organizationId, ?string $from = null, ?string $to = null): array
    {
        $organization = $this->organization($organizationId);
        $entries = FinancialEntry::query()
            ->with('clientService:id,name')
            ->where('organization_id', $organizationId)
            ->where('entry_type', FinancialEntryType::Cost)
            ->where('status', FinancialEntryStatus::Posted)
            ->whereNull('void_of_id')
            ->when($from, fn ($q) => $q->whereDate('occurred_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('occurred_on', '<=', $to))
            ->get(['client_service_id', 'amount', 'currency']);

        $grouped = [];
        foreach ($entries as $entry) {
            $key = $entry->client_service_id ?: 'unallocated';
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'client_service_id' => $entry->client_service_id,
                    'service_name' => $entry->clientService?->name ?: 'Unallocated',
                    'cost' => 0.0,
                ];
            }
            $grouped[$key]['cost'] += $this->toBase($entry, $organization);
        }

        usort($grouped, fn ($a, $b) => $b['cost'] <=> $a['cost']);

        return array_values($grouped);
    }

    public function mrr(string $organizationId, ?string $clientId = null): float
    {
        return (new MrrCalculator)->forOrganization($organizationId, $clientId);
    }

    private function sumPosted(
        string $organizationId,
        FinancialEntryType $type,
        ?string $clientId,
        ?string $from,
        ?string $to,
    ): float {
        $organization = $this->organization($organizationId);
        $entries = FinancialEntry::query()
            ->where('organization_id', $organizationId)
            ->where('entry_type', $type)
            ->where('status', FinancialEntryStatus::Posted)
            ->whereNull('void_of_id')
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->when($from, fn ($q) => $q->whereDate('occurred_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('occurred_on', '<=', $to))
            ->get(['amount', 'currency']);

        return round($entries->sum(fn (FinancialEntry $entry) => $this->toBase($entry, $organization)), 2);
    }

    private function organization(string $organizationId): ?Organization
    {
        return Organization::query()->find($organizationId);
    }

    private function toBase(FinancialEntry $entry, ?Organization $organization): float
    {
        $amount = (float) $entry->amount;
        $from = strtoupper((string) ($entry->currency ?: $organization?->currency ?: CurrencyConverter::LKR));
        $to = strtoupper((string) ($organization?->currency ?: $from));

        if ($from === $to) {
            return round($amount, 2);
        }

        $rate = $organization?->usd_lkr_rate !== null ? (float) $organization->usd_lkr_rate : null;

        try {
            return CurrencyConverter::convert($amount, $from, $to, $rate)['amount'];
        } catch (InvalidArgumentException) {
            return round($amount, 2);
        }
    }
}
