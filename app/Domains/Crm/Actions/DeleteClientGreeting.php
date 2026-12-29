<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\DB;

class DeleteClientGreeting
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(ClientGreeting $greeting): void
    {
        DB::transaction(function () use ($greeting) {
            $snapshot = $greeting->toArray();
            $greeting->delete();
            $this->auditLogger->log('greeting.deleted', $greeting, $snapshot, null);
            ActivityHelper::log('Greeting deleted', $greeting, [
                'headline' => $snapshot['headline'] ?? null,
            ]);
        });
    }
}
