<?php

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Crm\Models\Client;
use App\Domains\Crm\Models\ClientGreeting;
use App\Domains\Identity\Models\Organization;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function seedGreetingUser(): User
{
    $org = Organization::factory()->create(['name' => 'ARK CEYLON']);

    foreach ([
        'dashboard.view',
        'clients.view',
        'greetings.view',
        'greetings.create',
        'greetings.update',
        'greetings.delete',
    ] as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate('Administrator', 'web');
    $role->syncPermissions(Permission::all());

    $user = User::factory()->create([
        'organization_id' => $org->id,
        'email' => fake()->unique()->safeEmail(),
    ]);
    $user->assignRole($role);
    app()->instance('currentOrganizationId', $org->id);

    return $user;
}

it('creates a new year greeting as a draft', function () {
    $user = seedGreetingUser();
    $client = Client::factory()->create([
        'organization_id' => $user->organization_id,
        'company_name' => 'Digifinity',
    ]);

    $this->actingAs($user)
        ->post('/greetings', [
            'client_id' => $client->id,
            'year' => 2027,
            'headline' => 'A new year, with you',
            'personal_message' => 'Thank you for this year.',
            'signature' => 'ARK CEYLON',
            'expires_at' => '2027-01-31',
            'hide_message_after_open' => true,
            'show_year_together' => true,
        ])
        ->assertRedirect();

    $greeting = ClientGreeting::query()->where('client_id', $client->id)->first();

    expect($greeting)->not->toBeNull()
        ->and($greeting->status->value)->toBe('draft')
        ->and($greeting->hide_message_after_open)->toBeTrue()
        ->and($greeting->token)->not->toBeEmpty();
});

it('hides a draft greeting from the public link', function () {
    $user = seedGreetingUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $greeting = ClientGreeting::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'status' => 'draft',
    ]);

    $this->get('/g/'.$greeting->token)->assertNotFound();
});

it('lets a client open a published greeting and see the year together story', function () {
    $user = seedGreetingUser();
    $client = Client::factory()->create([
        'organization_id' => $user->organization_id,
        'company_name' => 'ArkCeylon',
        'trading_name' => 'ArkCeylon',
    ]);
    ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'name' => 'Shared Web Hosting - arkceylon.com',
        'status' => 'active',
    ]);
    $greeting = ClientGreeting::factory()->published()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'personal_message' => 'Thank you for trusting us.',
        'show_year_together' => true,
        'expires_at' => now()->addWeek(),
    ]);

    $this->get('/g/'.$greeting->token)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Public/Greeting')
            ->where('revealed', false)
            ->where('closedReason', null)
            ->where('brand.logo_url', asset('brand/logo-block.png'))
        );

    $this->post('/g/'.$greeting->token.'/open')->assertRedirect('/g/'.$greeting->token);

    $this->get('/g/'.$greeting->token)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('revealed', true)
            ->where('greeting.personal_message', 'Thank you for trusting us.')
            ->where('greeting.recipient', 'ArkCeylon')
            ->where('yearStory.lines.0', 'Thank you for walking this year with us, ArkCeylon.')
            ->where('yearStory.lines.1', 'We are glad to step into 2027 together.')
        );

    expect($greeting->fresh()->open_count)->toBe(1);
});

it('hides the personal message after the first open when configured', function () {
    $user = seedGreetingUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $greeting = ClientGreeting::factory()->published()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'personal_message' => 'A private note.',
        'hide_message_after_open' => true,
        'expires_at' => now()->addWeek(),
    ]);

    $this->post('/g/'.$greeting->token.'/open')->assertRedirect();

    $this->get('/g/'.$greeting->token)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('greeting.personal_message', 'A private note.')
        );

    $this->flushSession();

    $this->post('/g/'.$greeting->token.'/open')->assertRedirect();

    $this->get('/g/'.$greeting->token)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('revealed', true)
            ->where('greeting.personal_message', null)
        );
});

it('closes an expired greeting', function () {
    $user = seedGreetingUser();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $greeting = ClientGreeting::factory()->published()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'expires_at' => now()->subDay(),
    ]);

    $this->get('/g/'.$greeting->token)
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('closedReason', 'expired')
        );
});

it('shows greeting engagement summary and the greetings list', function () {
    $user = seedGreetingUser();
    $opened = Client::factory()->create([
        'organization_id' => $user->organization_id,
        'company_name' => 'Digifinity',
    ]);
    $waiting = Client::factory()->create([
        'organization_id' => $user->organization_id,
        'company_name' => 'Dry Expo',
    ]);
    Client::factory()->create([
        'organization_id' => $user->organization_id,
        'company_name' => 'Pepper Solutions',
    ]);

    ClientGreeting::factory()->published()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $opened->id,
        'open_count' => 3,
        'first_opened_at' => now()->subDay(),
        'last_opened_at' => now(),
    ]);
    ClientGreeting::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $waiting->id,
        'open_count' => 0,
    ]);

    $this->actingAs($user)
        ->get('/greetings')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Crm/Greetings/Index')
            ->where('summary.clients', 3)
            ->where('summary.greetings', 2)
            ->where('summary.published', 1)
            ->where('summary.opened', 1)
            ->where('summary.waiting', 1)
            ->where('summary.opens', 3)
            ->has('greetings.data', 2)
        );
});

it('denies greeting create without permission', function () {
    $user = seedGreetingUser();
    $user->syncRoles([]);
    $user->syncPermissions(['dashboard.view']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/greetings', [
            'client_id' => $client->id,
            'year' => 2027,
            'headline' => 'Nope',
            'hide_message_after_open' => false,
            'show_year_together' => true,
        ])
        ->assertForbidden();
});
