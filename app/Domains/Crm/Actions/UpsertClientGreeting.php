<?php

namespace App\Domains\Crm\Actions;

use App\Domains\Crm\Enums\GreetingOccasion;
use App\Domains\Crm\Enums\GreetingStatus;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpsertClientGreeting
{
    public function __construct(private AuditLogger $auditLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(?ClientGreeting $greeting, array $data): ClientGreeting
    {
        return DB::transaction(function () use ($greeting, $data) {
            $data['occasion'] = $data['occasion'] ?? GreetingOccasion::NewYear->value;
            $data['status'] = $data['status'] ?? GreetingStatus::Draft->value;

            if ($greeting) {
                $old = $greeting->toArray();
                $greeting->update($data);
                $greeting = $greeting->fresh(['client', 'contact']);
                $this->auditLogger->log('greeting.updated', $greeting, $old, $greeting->toArray());
                ActivityHelper::log('Greeting updated', $greeting, [
                    'headline' => $greeting->headline,
                ]);

                return $greeting;
            }

            $data['token'] = Str::lower(Str::random(40));
            $created = ClientGreeting::query()->create($data);
            $this->auditLogger->log('greeting.created', $created, null, $created->toArray());
            ActivityHelper::log('Greeting created', $created, [
                'headline' => $created->headline,
            ]);

            return $created->fresh(['client', 'contact']);
        });
    }
}
