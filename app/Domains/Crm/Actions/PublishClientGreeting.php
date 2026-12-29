<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Crm\Enums\GreetingStatus;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;

class PublishClientGreeting
{
    public function __construct(private AuditLogger $auditLogger) {}

    public function handle(ClientGreeting $greeting): ClientGreeting
    {
        $old = $greeting->toArray();
        $greeting->update(['status' => GreetingStatus::Published]);
        $greeting = $greeting->fresh(['client', 'contact']);
        $this->auditLogger->log('greeting.published', $greeting, $old, $greeting->toArray());
        ActivityHelper::log('Greeting published', $greeting, [
            'headline' => $greeting->headline,
        ]);

        return $greeting;
    }
}
