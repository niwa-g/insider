<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Crm\Enums\GreetingStatus;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;

class DisableClientGreeting
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(ClientGreeting $greeting): ClientGreeting
    {
        $old = $greeting->toArray();
        $greeting->update(['status' => GreetingStatus::Disabled]);
        $greeting = $greeting->fresh(['client', 'contact']);
        $this->auditLogger->log('greeting.disabled', $greeting, $old, $greeting->toArray());
        ActivityHelper::log('Greeting disabled', $greeting, [
            'headline' => $greeting->headline,
        ]);

        return $greeting;
    }
}
