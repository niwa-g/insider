<?php

namespace App\Domains\Catalog\Models;

use App\Models\User;
use App\Support\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientServiceHistory extends Model
{
    use BelongsToOrganization;
    use HasUlids;

    protected $fillable = [
        'organization_id',
        'client_service_id',
        'invoice_id',
        'event',
        'occurred_on',
        'period_start',
        'period_end',
        'currency',
        'fx_rate',
        'cost',
        'cost_base',
        'selling_price',
        'selling_price_base',
        'changed_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'fx_rate' => 'decimal:6',
            'cost' => 'decimal:2',
            'cost_base' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'selling_price_base' => 'decimal:2',
        ];
    }

    public function clientService(): BelongsTo
    {
        return $this->belongsTo(ClientService::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(\App\Domains\Finance\Models\Invoice::class);
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
