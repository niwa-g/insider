<?php

namespace App\Domains\Catalog\Actions;

use App\Domains\Catalog\Models\ClientService;

class EnsureClientServiceHistory
{
    public function __construct(private RecordClientServiceHistory $record) {}

    public function handle(ClientService $service): void
    {
        if ($service->histories()->exists()) {
            return;
        }

        $start = $service->start_date?->toDateString()
            ?? $service->created_at?->toDateString()
            ?? now()->toDateString();

        $this->record->handle(
            $service,
            'assigned',
            $start,
            $start,
            $this->record->periodEndBefore($service->renewal_date?->toDateString()),
            'Opening fee from service start',
        );
    }
}
