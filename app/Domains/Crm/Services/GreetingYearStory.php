<?php

namespace App\Domains\Crm\Services;

use App\Domains\Crm\Models\Client;

class GreetingYearStory
{
    /**
     * @return array{
     *     lines: array<int, string>
     * }
     */
    public function for(Client $client, int $year): array
    {
        $name = $this->displayName($client);

        return [
            'lines' => [
                'Thank you for walking this year with us, '.$name.'.',
                'We are glad to step into '.$year.' together.',
            ],
        ];
    }

    public function displayName(Client $client): string
    {
        $trading = is_string($client->trading_name) ? trim($client->trading_name) : '';

        return $trading !== '' ? $trading : $client->company_name;
    }
}
