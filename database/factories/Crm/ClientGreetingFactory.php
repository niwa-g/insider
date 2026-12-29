<?php

namespace Database\Factories\Crm;

use App\Domains\Crm\Enums\GreetingOccasion;
use App\Domains\Crm\Enums\GreetingStatus;
use App\Domains\Crm\Models\Client;
use App\Domains\Crm\Models\ClientGreeting;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ClientGreeting>
 */
class ClientGreetingFactory extends Factory
{
    protected $model = ClientGreeting::class;

    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'token' => Str::lower(Str::random(40)),
            'occasion' => GreetingOccasion::NewYear,
            'year' => 2027,
            'headline' => 'A new year, with you',
            'personal_message' => 'Thank you for trusting us with your digital world.',
            'signature' => 'The team',
            'status' => GreetingStatus::Draft,
            'expires_at' => now()->addDays(30),
            'hide_message_after_open' => false,
            'show_year_together' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ClientGreeting $greeting): void {
            if (! $greeting->organization_id && $greeting->client_id) {
                $greeting->organization_id = Client::withoutGlobalScopes()->find($greeting->client_id)?->organization_id;
            }
        });
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => GreetingStatus::Published]);
    }
}
