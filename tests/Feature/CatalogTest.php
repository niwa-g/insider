<?php

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ServiceCategory;
use App\Domains\Catalog\Models\ServiceType;
use App\Domains\Crm\Models\Client;
use App\Domains\Finance\Enums\RenewalStatus;
use App\Domains\Finance\Models\Renewal;
use App\Domains\Identity\Models\Organization;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function seedCatalogUser(string $role = 'Administrator'): User
{
    $org = Organization::factory()->create();

    foreach ([
        'dashboard.view',
        'service_catalog.view',
        'service_catalog.create',
        'service_catalog.update',
        'service_catalog.delete',
        'client_services.view',
        'client_services.create',
        'client_services.update',
        'client_services.delete',
        'renewals.view',
        'renewals.update',
    ] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $roleModel = Role::findOrCreate($role, 'web');
    $roleModel->syncPermissions(Permission::all());

    $user = User::factory()->create([
        'organization_id' => $org->id,
        'email' => fake()->unique()->safeEmail(),
    ]);
    $user->assignRole($roleModel);

    app()->instance('currentOrganizationId', $org->id);

    return $user;
}

it('lists service categories for authorized users', function () {
    $user = seedCatalogUser();
    ServiceCategory::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->get('/service-categories')
        ->assertOk();
});

it('creates a service type in the catalog', function () {
    $user = seedCatalogUser();
    $category = ServiceCategory::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/service-types', [
            'service_category_id' => $category->id,
            'name' => 'Managed VPS',
            'code' => 'VPS-MGD',
            'billing_type' => 'recurring',
            'billing_cycle' => 'monthly',
            'default_cost' => 40,
            'default_selling_price' => 99,
            'status' => 'active',
        ])
        ->assertRedirect();

    expect(ServiceType::query()->where('code', 'VPS-MGD')->exists())->toBeTrue();
});

it('assigns a client service and syncs a renewal', function () {
    $user = seedCatalogUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/client-services', [
            'client_id' => $client->id,
            'service_type_id' => $type->id,
            'name' => 'Prod VPS',
            'billing_type' => 'recurring',
            'billing_cycle' => 'monthly',
            'cost' => 40,
            'selling_price' => 99,
            'renewal_date' => now()->addDays(15)->toDateString(),
            'status' => 'active',
            'account_manager_id' => $user->id,
        ])
        ->assertRedirect();

    $service = ClientService::query()->where('name', 'Prod VPS')->first();
    expect($service)->not->toBeNull();

    $renewal = Renewal::query()
        ->where('renewable_type', ClientService::class)
        ->where('renewable_id', $service->id)
        ->first();

    expect($renewal)->not->toBeNull()
        ->and($renewal->title)->toBe('Prod VPS')
        ->and($renewal->status)->not->toBe(RenewalStatus::Cancelled);
});

it('converts a USD client service price to LKR', function () {
    $user = seedCatalogUser();
    $user->organization->update([
        'currency' => 'LKR',
        'usd_lkr_rate' => 300,
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/client-services', [
            'client_id' => $client->id,
            'service_type_id' => $type->id,
            'name' => 'Ark CMS Subscription',
            'billing_type' => 'recurring',
            'billing_cycle' => 'monthly',
            'currency' => 'USD',
            'cost' => 0,
            'selling_price' => 15,
            'status' => 'active',
        ])
        ->assertRedirect();

    $service = ClientService::query()->where('name', 'Ark CMS Subscription')->first();

    expect($service)->not->toBeNull()
        ->and($service->currency)->toBe('USD')
        ->and((float) $service->selling_price)->toBe(15.0)
        ->and((float) $service->selling_price_base)->toBe(4500.0)
        ->and((float) $service->recurring_revenue)->toBe(4500.0)
        ->and((float) $service->fx_rate)->toBe(300.0);
});

it('scopes client services to the current organization', function () {
    $user = seedCatalogUser();
    $otherOrg = Organization::factory()->create();

    ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'name' => 'Mine',
    ]);

    $otherClient = Client::factory()->create(['organization_id' => $otherOrg->id]);
    $otherCategory = ServiceCategory::factory()->create(['organization_id' => $otherOrg->id]);
    $otherType = ServiceType::factory()->create([
        'organization_id' => $otherOrg->id,
        'service_category_id' => $otherCategory->id,
    ]);

    ClientService::withoutGlobalScopes()->create([
        'organization_id' => $otherOrg->id,
        'client_id' => $otherClient->id,
        'service_type_id' => $otherType->id,
        'name' => 'Theirs',
        'billing_type' => 'recurring',
        'billing_cycle' => 'monthly',
        'cost' => 10,
        'selling_price' => 20,
        'recurring_revenue' => 20,
        'status' => 'active',
    ]);

    expect(ClientService::query()->pluck('name')->all())->toBe(['Mine']);
});

it('marks a renewal as renewed and advances the next date', function () {
    $user = seedCatalogUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $renewalDate = now()->addDays(5)->toDateString();

    $startDate = now()->subMonths(2)->toDateString();

    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'start_date' => $startDate,
        'renewal_date' => $renewalDate,
        'billing_cycle' => 'monthly',
        'status' => 'active',
    ]);

    app(\App\Domains\Finance\Actions\SyncRenewalFromClientService::class)->handle($service);
    $renewal = Renewal::query()->where('renewable_id', $service->id)->firstOrFail();

    $this->actingAs($user)
        ->post("/renewals/{$renewal->id}/renew")
        ->assertRedirect();

    $service->refresh();
    expect($service->renewal_date?->toDateString())
        ->toBe(\Carbon\Carbon::parse($renewalDate)->addMonth()->toDateString())
        ->and($service->start_date?->toDateString())->toBe($startDate);
});

it('records fee history from the original start date', function () {
    $user = seedCatalogUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $startDate = now()->subYear()->toDateString();

    $this->actingAs($user)
        ->post('/client-services', [
            'client_id' => $client->id,
            'service_type_id' => $type->id,
            'name' => 'Shared Hosting',
            'start_date' => $startDate,
            'billing_type' => 'recurring',
            'billing_cycle' => 'yearly',
            'cost' => 40,
            'selling_price' => 100,
            'renewal_date' => now()->addDays(10)->toDateString(),
            'status' => 'active',
        ])
        ->assertRedirect();

    $service = ClientService::query()->where('name', 'Shared Hosting')->firstOrFail();

    $this->actingAs($user)
        ->put("/client-services/{$service->id}", [
            'client_id' => $client->id,
            'service_type_id' => $type->id,
            'name' => 'Shared Hosting',
            'start_date' => $startDate,
            'billing_type' => 'recurring',
            'billing_cycle' => 'yearly',
            'cost' => 40,
            'selling_price' => 150,
            'renewal_date' => $service->renewal_date?->toDateString(),
            'status' => 'active',
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->get("/client-services/{$service->id}")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Finance/ClientServices/Show')
            ->where('service.start_date', $startDate)
            ->has('history', 2)
            ->where('history.0.event', 'assigned')
            ->where('history.0.occurred_on', $startDate)
            ->where('history.1.event', 'price_changed'));
});

it('lets users add and edit client service history', function () {
    $user = seedCatalogUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'selling_price' => 100,
        'currency' => 'LKR',
        'start_date' => '2025-01-01',
    ]);

    $this->actingAs($user)
        ->post("/client-services/{$service->id}/history", [
            'event' => 'price_changed',
            'occurred_on' => '2025-06-01',
            'period_start' => '2025-06-01',
            'period_end' => '2025-12-31',
            'currency' => 'LKR',
            'cost' => 40,
            'selling_price' => 80,
            'notes' => 'Old hosting fee',
        ])
        ->assertRedirect("/client-services/{$service->id}");

    $history = $service->histories()->where('notes', 'Old hosting fee')->firstOrFail();
    expect((float) $history->selling_price)->toBe(80.0)
        ->and($history->occurred_on?->toDateString())->toBe('2025-06-01');

    $this->actingAs($user)
        ->put("/client-services/{$service->id}/history/{$history->id}", [
            'event' => 'renewed',
            'occurred_on' => '2025-06-01',
            'period_start' => '2025-06-01',
            'period_end' => '2026-05-31',
            'currency' => 'LKR',
            'cost' => 40,
            'selling_price' => 90,
            'notes' => 'Corrected renewal fee',
        ])
        ->assertRedirect("/client-services/{$service->id}");

    $history->refresh();
    expect($history->event)->toBe('renewed')
        ->and((float) $history->selling_price)->toBe(90.0)
        ->and($history->notes)->toBe('Corrected renewal fee');
});

it('denies catalog create without permission', function () {
    $user = seedCatalogUser();
    $user->syncRoles([]);
    $user->syncPermissions(['dashboard.view']);

    $this->actingAs($user)
        ->post('/service-categories', [
            'name' => 'Blocked',
            'status' => 'active',
        ])
        ->assertForbidden();
});
