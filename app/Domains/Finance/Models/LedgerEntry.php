<?php

namespace App\Domains\Finance\Models;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Models\User;
use App\Support\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    use BelongsToOrganization;
    use HasUlids;

    protected $fillable = [
        'organization_id',
        'money_account_id',
        'occurred_on',
        'direction',
        'amount',
        'currency',
        'description',
        'source_type',
        'source_id',
        'counterpart_account_id',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'direction' => LedgerDirection::class,
            'amount' => 'decimal:2',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function counterpart(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'counterpart_account_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
