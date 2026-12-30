<?php

namespace App\Domains\Crm\Services;

use App\Domains\Crm\Models\Client;
use App\Domains\Crm\Models\ClientGreeting;

class GreetingEngagement
{
    /**
     * @return array{
     *     clients: int,
     *     greetings: int,
     *     published: int,
     *     opened: int,
     *     waiting: int,
     *     opens: int
     * }
     */
    public function summary(): array
    {
        $greetings = ClientGreeting::query()->get();

        return [
            'clients' => Client::query()->count(),
            'greetings' => $greetings->count(),
            'published' => $greetings->filter(fn (ClientGreeting $greeting) => $greeting->statusValue() === 'published')->count(),
            'opened' => $greetings->filter(fn (ClientGreeting $greeting) => $greeting->first_opened_at !== null)->count(),
            'waiting' => $greetings->filter(fn (ClientGreeting $greeting) => $greeting->first_opened_at === null)->count(),
            'opens' => (int) $greetings->sum('open_count'),
        ];
    }
}
