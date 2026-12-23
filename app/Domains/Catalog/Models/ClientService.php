<?php

namespace App\Domains\Catalog\Models;

use App\Domains\Catalog\Enums\BillingCycle;
use App\Domains\Catalog\Enums\BillingType;
use App\Domains\Catalog\Enums\ClientServiceStatus;
use App\Domains\Crm\Models\Client;
use App\Domains\Finance\Models\Renewal;
use App\Domains\Finance\Models\Vendor;
use App\Models\User;
use App\Support\Concerns\BelongsToClient;
use App\Support\Concerns\BelongsToOrganization;
use Database\Factories\Catalog\ClientServiceFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientService extends Model
{
    use BelongsToClient;
    use BelongsToOrganization;

    /** @use HasFactory<ClientServiceFactory> */
    use HasFactory;

    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'client_id',
        'service_type_id',
        'project_id',
        'name',
        'start_date',
        'end_date',
        'renewal_date',
        'billing_type',
        'billing_cycle',
        'currency',
        'fx_rate',
        'cost',
        'cost_base',
        'selling_price',
        'selling_price_base',
        'recurring_revenue',
        'provider',
        'vendor_id',
        'account_manager_id',
        'technical_owner_id',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'renewal_date' => 'date',
            'billing_type' => BillingType::class,
            'billing_cycle' => BillingCycle::class,
            'fx_rate' => 'decimal:6',
            'cost' => 'decimal:2',
            'cost_base' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'selling_price_base' => 'decimal:2',
            'recurring_revenue' => 'decimal:2',
            'status' => ClientServiceStatus::class,
        ];
    }

    protected static function newFactory(): ClientServiceFactory
    {
        return ClientServiceFactory::new();
    }

    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(ServiceType::class);
    }

    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_manager_id');
    }

    public function technicalOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technical_owner_id');
    }

    public function renewal(): MorphOne
    {
        return $this->morphOne(Renewal::class, 'renewable');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ClientServiceHistory::class)->orderBy('occurred_on')->orderBy('created_at');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function margin(): float
    {
        return (float) ($this->selling_price_base ?: $this->selling_price)
            - (float) ($this->cost_base ?: $this->cost);
    }

    public function periodLabel(): ?string
    {
        return match ($this->billing_cycle) {
            BillingCycle::Monthly => '1 month',
            BillingCycle::Quarterly => '3 months',
            BillingCycle::SemiAnnual => '6 months',
            BillingCycle::Yearly => '1 year',
            default => $this->billing_type === BillingType::OneTime ? 'One-time' : null,
        };
    }

    /**
     * @return array{start: ?string, end: ?string, label: ?string, renewal: bool}
     */
    public function billedPeriod(?ClientServiceHistory $applied = null): array
    {
        $renewal = $this->billing_type === BillingType::Recurring && $this->renewal_date !== null;

        if ($applied?->period_start) {
            return [
                'start' => $applied->period_start->toDateString(),
                'end' => $applied->period_end?->toDateString(),
                'label' => $this->periodLabel(),
                'renewal' => $applied->event === 'renewed' || $renewal,
            ];
        }

        $last = $this->latestHistoryPeriod();
        if ($last?->period_start) {
            $start = $last->period_end
                ? $last->period_end->copy()->addDay()
                : $this->advanceDate($last->period_start->copy());

            return [
                'start' => $start->toDateString(),
                'end' => $this->advanceDate($start->copy())->subDay()->toDateString(),
                'label' => $this->periodLabel(),
                'renewal' => true,
            ];
        }

        if ($renewal) {
            $start = $this->renewal_date->copy();

            return [
                'start' => $start->toDateString(),
                'end' => $this->advanceDate($start->copy())->subDay()->toDateString(),
                'label' => $this->periodLabel(),
                'renewal' => true,
            ];
        }

        return [
            'start' => $this->start_date?->toDateString(),
            'end' => $this->end_date?->toDateString() ?? $this->renewal_date?->copy()->subDay()->toDateString(),
            'label' => $this->periodLabel(),
            'renewal' => false,
        ];
    }

    private function latestHistoryPeriod(): ?ClientServiceHistory
    {
        $histories = $this->relationLoaded('histories')
            ? $this->histories
            : $this->histories()->get();

        return $histories
            ->filter(fn (ClientServiceHistory $row) => $row->period_start !== null)
            ->sortByDesc(fn (ClientServiceHistory $row) => ($row->period_end ?? $row->period_start)?->format('Y-m-d').$row->created_at)
            ->first();
    }

    private function advanceDate(\Carbon\CarbonInterface $from): \Carbon\CarbonInterface
    {
        return match ($this->billing_cycle) {
            BillingCycle::Monthly => $from->addMonth(),
            BillingCycle::Quarterly => $from->addMonths(3),
            BillingCycle::SemiAnnual => $from->addMonths(6),
            default => $from->addYear(),
        };
    }
}
