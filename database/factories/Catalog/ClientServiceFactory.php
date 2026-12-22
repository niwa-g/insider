<?php

namespace Database\Factories\Catalog;

use App\Domains\Catalog\Enums\BillingCycle;
use App\Domains\Catalog\Enums\BillingType;
use App\Domains\Catalog\Enums\ClientServiceStatus;
use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ServiceType;
use App\Domains\Crm\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientService>
 */
class ClientServiceFactory extends Factory
{
    protected $model = ClientService::class;

    public function definition(): array
    {
        $cost = fake()->randomFloat(2, 20, 150);
        $price = $cost + fake()->randomFloat(2, 30, 200);

        return [
            'client_id' => Client::factory(),
            'service_type_id' => ServiceType::factory(),
            'name' => fake()->words(3, true).' Service',
            'start_date' => now()->subMonth()->toDateString(),
            'renewal_date' => now()->addDays(fake()->numberBetween(7, 90))->toDateString(),
            'billing_type' => BillingType::Recurring,
            'billing_cycle' => BillingCycle::Monthly,
            'currency' => 'USD',
            'fx_rate' => 1,
            'cost' => $cost,
            'cost_base' => $cost,
            'selling_price' => $price,
            'selling_price_base' => $price,
            'recurring_revenue' => $price,
            'status' => ClientServiceStatus::Active,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (ClientService $service): void {
            if (! $service->organization_id && $service->client_id) {
                $service->organization_id = Client::query()->find($service->client_id)?->organization_id;
            }

            if ($service->organization_id) {
                $currency = \App\Domains\Identity\Models\Organization::query()
                    ->whereKey($service->organization_id)
                    ->value('currency') ?: 'USD';
                $service->currency = $currency;
            }

            $service->cost_base = $service->cost;
            $service->selling_price_base = $service->selling_price;
            $service->fx_rate = 1;
        });
    }
}
