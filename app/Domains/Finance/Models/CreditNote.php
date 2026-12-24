<?php

namespace App\Domains\Finance\Models;

use App\Domains\Crm\Models\Client;
use App\Domains\Finance\Enums\CreditNoteKind;
use App\Domains\Finance\Enums\CreditNoteStatus;
use App\Support\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class CreditNote extends Model
{
    use BelongsToOrganization;
    use HasUlids;
    use SoftDeletes;

    protected $fillable = [
        'organization_id',
        'kind',
        'number',
        'status',
        'client_id',
        'vendor_id',
        'invoice_id',
        'vendor_bill_id',
        'financial_entry_id',
        'money_account_id',
        'amount',
        'currency',
        'issue_date',
        'reason',
        'notes',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => CreditNoteKind::class,
            'status' => CreditNoteStatus::class,
            'amount' => 'decimal:2',
            'issue_date' => 'date',
            'refunded_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function vendorBill(): BelongsTo
    {
        return $this->belongsTo(VendorBill::class);
    }

    public function financialEntry(): BelongsTo
    {
        return $this->belongsTo(FinancialEntry::class);
    }

    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }
}
