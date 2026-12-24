<?php

namespace App\Domains\Finance\Models;

use App\Domains\Finance\Enums\ReimbursementStatus;
use App\Models\User;
use App\Support\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReimbursementPayable extends Model
{
    use BelongsToOrganization;
    use HasUlids;

    protected $fillable = [
        'organization_id',
        'user_id',
        'money_account_id',
        'vendor_bill_id',
        'vendor_bill_payment_id',
        'amount',
        'currency',
        'status',
        'incurred_on',
        'settled_on',
        'settled_from_account_id',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => ReimbursementStatus::class,
            'incurred_on' => 'date',
            'settled_on' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'money_account_id');
    }

    public function settledFrom(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'settled_from_account_id');
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }
}
