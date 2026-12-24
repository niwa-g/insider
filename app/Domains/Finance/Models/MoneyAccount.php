<?php

namespace App\Domains\Finance\Models;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Models\User;
use App\Support\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MoneyAccount extends Model
{
    use BelongsToOrganization;
    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'owner_user_id',
        'name',
        'type',
        'currency',
        'bank_name',
        'account_name',
        'account_number',
        'branch',
        'opening_balance',
        'opening_on',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => MoneyAccountType::class,
            'opening_balance' => 'decimal:2',
            'opening_on' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class)->orderBy('occurred_on')->orderBy('created_at');
    }

    public function currentBalance(): float
    {
        $in = (float) $this->ledgerEntries()
            ->whereDate('occurred_on', '>=', $this->opening_on)
            ->where('direction', LedgerDirection::In)
            ->sum('amount');
        $out = (float) $this->ledgerEntries()
            ->whereDate('occurred_on', '>=', $this->opening_on)
            ->where('direction', LedgerDirection::Out)
            ->sum('amount');

        return round((float) $this->opening_balance + $in - $out, 2);
    }

    /** @return list<array{id: string, name: string, type: string, currency: string}> */
    public static function optionsFor(?string $organizationId = null): array
    {
        return self::query()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'currency'])
            ->map(fn (self $account) => [
                'id' => $account->id,
                'name' => $account->name,
                'type' => $account->getRawOriginal('type'),
                'currency' => $account->currency,
            ])
            ->all();
    }

    public static function defaultBankId(?string $organizationId = null): ?string
    {
        return self::defaultPayAccountId($organizationId);
    }

    public static function defaultPayAccountId(?string $organizationId = null): ?string
    {
        $accounts = self::query()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'type']);

        return $accounts->first(fn (self $account) => $account->type === MoneyAccountType::Bank)?->id
            ?? $accounts->first(fn (self $account) => $account->type === MoneyAccountType::Cash)?->id
            ?? $accounts->first()?->id;
    }

    public static function hasActive(?string $organizationId = null): bool
    {
        return self::query()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->where('is_active', true)
            ->exists();
    }
}
