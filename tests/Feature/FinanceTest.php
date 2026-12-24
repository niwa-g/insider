<?php

use App\Domains\Catalog\Enums\BillingType;
use App\Domains\Catalog\Enums\ClientServiceStatus;
use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ServiceType;
use App\Domains\Crm\Models\Client;
use App\Domains\Finance\Enums\FinancialEntryStatus;
use App\Domains\Finance\Enums\FinancialEntryType;
use App\Domains\Finance\Models\FinancialEntry;
use App\Domains\Finance\Services\MrrCalculator;
use App\Domains\Finance\Services\ProfitabilityCalculator;
use App\Domains\Identity\Models\Organization;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function seedFinanceUser(array $permissions): User
{
    $org = Organization::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate('Finance Tester', 'web');
    $role->syncPermissions($permissions);

    $user = User::factory()->create([
        'organization_id' => $org->id,
        'email' => fake()->unique()->safeEmail(),
    ]);
    $user->assignRole($role);

    app()->instance('currentOrganizationId', $org->id);

    return $user;
}

it('lists financial entries for authorized users', function () {
    $user = seedFinanceUser([
        'financial_entries.view',
        'financial_entries.create',
    ]);

    FinancialEntry::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->get('/financial-entries')
        ->assertOk();
});

it('creates a draft financial entry', function () {
    $user = seedFinanceUser([
        'financial_entries.view',
        'financial_entries.create',
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/financial-entries', [
            'client_id' => $client->id,
            'entry_type' => 'revenue',
            'category' => 'hosting',
            'description' => 'Test revenue entry',
            'amount' => 150,
            'occurred_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    $entry = FinancialEntry::query()->where('description', 'Test revenue entry')->first();
    expect($entry)->not->toBeNull();
    expect($entry->status)->toBe(FinancialEntryStatus::Draft);
});

it('posts a draft entry', function () {
    $user = seedFinanceUser([
        'financial_entries.view',
        'financial_entries.post',
    ]);
    $entry = FinancialEntry::factory()->create([
        'organization_id' => $user->organization_id,
        'status' => FinancialEntryStatus::Draft,
    ]);

    $this->actingAs($user)
        ->post("/financial-entries/{$entry->id}/post")
        ->assertRedirect();

    expect($entry->fresh()->status)->toBe(FinancialEntryStatus::Posted);
});

it('void creates reversing entry and profit calculator ignores voided original', function () {
    $user = seedFinanceUser([
        'financial_entries.view',
        'financial_entries.post',
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $entry = FinancialEntry::factory()->posted()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'entry_type' => FinancialEntryType::Revenue,
        'amount' => 200,
        'occurred_on' => now()->toDateString(),
    ]);

    $calculator = app(ProfitabilityCalculator::class);
    expect($calculator->forOrganization($user->organization_id)['revenue'])->toBe(200.0);

    $this->actingAs($user)
        ->post("/financial-entries/{$entry->id}/void")
        ->assertRedirect();

    $entry->refresh();
    expect($entry->status)->toBe(FinancialEntryStatus::Void);
    expect(FinancialEntry::query()->where('void_of_id', $entry->id)->exists())->toBeTrue();

    $totals = $calculator->forOrganization($user->organization_id);
    expect($totals['revenue'])->toBe(0.0);
    expect($totals['cost'])->toBe(0.0);
    expect($totals['profit'])->toBe(0.0);
});

it('calculates MRR from active recurring client services', function () {
    $user = seedFinanceUser(['finance_reports.view']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);

    ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'billing_type' => BillingType::Recurring,
        'status' => ClientServiceStatus::Active,
        'recurring_revenue' => 99,
        'selling_price' => 99,
    ]);

    ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'billing_type' => BillingType::Recurring,
        'status' => ClientServiceStatus::Active,
        'recurring_revenue' => 0,
        'selling_price' => 50,
    ]);

    $mrr = app(MrrCalculator::class)->forOrganization($user->organization_id);
    expect($mrr)->toBe(149.0);
});

it('scopes financial entries to organization', function () {
    $user = seedFinanceUser(['financial_entries.view']);
    $otherOrg = Organization::factory()->create();

    FinancialEntry::factory()->create(['organization_id' => $user->organization_id]);
    FinancialEntry::factory()->create(['organization_id' => $otherOrg->id]);

    expect(FinancialEntry::query()->count())->toBe(1);
});

it('denies financial entry access without permission', function () {
    $user = seedFinanceUser(['dashboard.view']);

    $this->actingAs($user)
        ->get('/financial-entries')
        ->assertForbidden();
});

it('numbers invoices by year timestamp and yearly sequence', function () {
    $this->travelTo('2026-11-11 09:15:30');

    $user = seedFinanceUser(['invoices.view', 'invoices.create']);
    $client = Client::factory()->create([
        'organization_id' => $user->organization_id,
        'client_code' => 'NUWAN-KEIL',
    ]);

    $payload = [
        'client_id' => $client->id,
        'issue_date' => '2026-11-11',
        'discount_type' => 'flat',
        'discount_value' => 0,
        'tax_amount' => 0,
        'lines' => [
            [
                'description' => 'Hosting renewal',
                'quantity' => 1,
                'unit_price' => 6500,
                'client_service_id' => null,
            ],
        ],
    ];

    $this->actingAs($user)->post('/invoices', $payload)->assertRedirect();
    $this->actingAs($user)->post('/invoices', $payload)->assertRedirect();

    $timestamp = now()->timestamp;
    $numbers = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->orderBy('number')
        ->pluck('number')
        ->all();

    expect($numbers)->toBe([
        '2026-'.$timestamp.'-001',
        '2026-'.$timestamp.'-002',
    ]);

    \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->where('number', '2026-'.$timestamp.'-002')
        ->update(['number' => '2026-'.$timestamp.'-007']);

    $this->actingAs($user)->post('/invoices', $payload)->assertRedirect();

    expect(
        \App\Domains\Finance\Models\Invoice::query()
            ->where('client_id', $client->id)
            ->where('number', '2026-'.$timestamp.'-008')
            ->exists()
    )->toBeTrue();
});

it('shows the renewal date range on the invoice', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'name' => 'Shared Web Hosting - mcsmatale.lk',
        'start_date' => '2026-03-14',
        'renewal_date' => '2027-03-14',
        'billing_type' => BillingType::Recurring,
        'billing_cycle' => 'yearly',
        'selling_price' => 6500,
        'status' => ClientServiceStatus::Active,
    ]);
    \App\Domains\Catalog\Models\ClientServiceHistory::query()->create([
        'organization_id' => $user->organization_id,
        'client_service_id' => $service->id,
        'event' => 'assigned',
        'occurred_on' => '2026-03-14',
        'period_start' => '2026-03-14',
        'period_end' => '2027-03-13',
        'currency' => 'LKR',
        'selling_price' => 6500,
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => '2026-12-23',
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Shared Web Hosting - mcsmatale.lk',
                    'quantity' => 1,
                    'unit_price' => 6500,
                    'client_service_id' => $service->id,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();
    $invoice->load(['client', 'organization', 'lines.clientService.serviceType']);

    $html = view('pdf.invoice', [
        'invoice' => $invoice,
        'organization' => $invoice->organization,
        'client' => $invoice->client,
        'appliedPeriods' => collect(),
    ])->render();

    expect($html)
        ->toContain('Service period: 1 year')
        ->toContain('14th March 2027')
        ->toContain('13th March 2028');

    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/pay")->assertRedirect();

    $invoice->refresh()->load(['client', 'organization', 'lines.clientService.serviceType']);
    $paidHtml = view('pdf.invoice', [
        'invoice' => $invoice,
        'organization' => $invoice->organization,
        'client' => $invoice->client,
        'appliedPeriods' => \App\Domains\Catalog\Models\ClientServiceHistory::query()
            ->where('invoice_id', $invoice->id)
            ->get()
            ->keyBy('client_service_id'),
    ])->render();

    expect($paidHtml)
        ->toContain('14th March 2027')
        ->toContain('13th March 2028')
        ->and($service->fresh()->renewal_date?->toDateString())->toBe('2028-03-14');
});

it('downloads an invoice as pdf', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 150,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    $this->actingAs($user)
        ->get("/invoices/{$invoice->id}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('includes bank payment details on the invoice pdf', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create']);
    $organization = Organization::query()->findOrFail($user->organization_id);
    $organization->update([
        'legal_name' => 'ARKCeylon Innovations (PVT) LTD',
        'tagline' => 'INNOVATION • TECHNOLOGY • GROWTH',
        'website' => 'https://arkceylon.com',
        'email' => 'info@arkceylon.com',
        'phone' => '+94 77 8111 886',
        'country' => 'LK',
        'bank_name' => 'Commercial Bank',
        'bank_account_name' => 'Arkceylon Innovations PVT LTD',
        'bank_account_number' => '1000gfdgfd785133',
        'bank_branch' => 'Borella',
    ]);
    $logoSource = public_path('brand/arkceylon-logo.png');
    if (is_file($logoSource)) {
        $logoPath = 'organizations/'.$organization->id.'/logo.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($logoPath, file_get_contents($logoSource));
        $organization->update(['logo_path' => $logoPath]);
    }
    $client = Client::factory()->create([
        'organization_id' => $user->organization_id,
        'company_name' => 'Dental Care by Dr. Pradeep',
        'address' => '97A, Kandy Road, Matale',
        'country' => 'LK',
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => '2026-11-11',
            'due_date' => '2026-11-11',
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'notes' => 'This invoice is for a one-year hosting renewal.',
            'lines' => [
                [
                    'description' => 'Hosting renewal – 1 year',
                    'quantity' => 1,
                    'unit_price' => 6500,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();
    $invoice->load(['client', 'organization', 'lines.clientService.serviceType']);

    $logoFile = public_path('brand/arkceylon-logo.png');
    $html = view('pdf.invoice', [
        'invoice' => $invoice,
        'organization' => $invoice->organization,
        'client' => $invoice->client,
        'logoPath' => is_file($logoFile)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoFile))
            : null,
    ])->render();

    expect($html)
        ->toContain('alt=""')
        ->not->toContain('alt="ARKCeylon Innovations (PVT) LTD"')
        ->toContain('ARKCeylon Innovations (PVT) LTD')
        ->toContain('INNOVATION • TECHNOLOGY • GROWTH')
        ->toContain('Dental Care by Dr. Pradeep')
        ->toContain('Commercial Bank')
        ->toContain('Arkceylon Innovations PVT LTD')
        ->toContain('1000gfdgfd785133')
        ->toContain('Borella')
        ->toContain('Please use '.$invoice->number.' as the payment reference.')
        ->toContain('Not included')
        ->toContain('TOTAL DUE');

    $pdf = $this->actingAs($user)
        ->get("/invoices/{$invoice->id}/pdf")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    expect($pdf->getContent())->toContain('/Subtype /Image');
});

it('downloads a receipt only after invoice is paid', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 150,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    $this->actingAs($user)
        ->get("/invoices/{$invoice->id}/receipt")
        ->assertRedirect();

    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/send")
        ->assertRedirect();

    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/pay")
        ->assertRedirect();

    $this->actingAs($user)
        ->get("/invoices/{$invoice->id}/receipt")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('records partial payments and posts revenue when fully paid', function () {
    $user = seedFinanceUser([
        'invoices.view',
        'invoices.create',
        'invoices.update',
        'financial_entries.view',
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Hosting',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();

    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 40,
            'method' => 'bank_transfer',
            'paid_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    $invoice->refresh();
    expect($invoice->status->value)->toBe('sent')
        ->and($invoice->amountPaid())->toBe(40.0)
        ->and(\App\Domains\Finance\Models\FinancialEntry::query()->where('invoice_id', $invoice->id)->count())->toBe(0);

    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 60,
            'method' => 'card',
            'paid_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    $invoice->refresh();
    expect($invoice->status->value)->toBe('paid')
        ->and($invoice->amountPaid())->toBe(100.0);

    $revenue = \App\Domains\Finance\Models\FinancialEntry::query()
        ->where('invoice_id', $invoice->id)
        ->where('entry_type', 'revenue')
        ->where('status', 'posted')
        ->first();

    expect($revenue)->not->toBeNull()
        ->and((float) $revenue->amount)->toBe(100.0);
});

it('submits, approves and pays an expense claim posting a cost entry', function () {
    $approver = seedFinanceUser([
        'financial_entries.view',
        'financial_entries.create',
        'financial_entries.post',
    ]);

    $claimantUser = \App\Models\User::factory()->create([
        'organization_id' => $approver->organization_id,
    ]);
    foreach (['financial_entries.view', 'financial_entries.create'] as $permission) {
        \Spatie\Permission\Models\Permission::findOrCreate($permission, 'web');
    }
    $claimantRole = \Spatie\Permission\Models\Role::findOrCreate('Claimant', 'web');
    $claimantRole->syncPermissions(['financial_entries.view', 'financial_entries.create']);
    $claimantUser->assignRole($claimantRole);
    app()->instance('currentOrganizationId', $approver->organization_id);

    $this->actingAs($claimantUser)
        ->post('/expense-claims', [
            'title' => 'Taxi to client site',
            'category' => 'transport',
            'amount' => 25,
            'incurred_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    $claim = \App\Domains\Finance\Models\ExpenseClaim::query()
        ->where('claimant_id', $claimantUser->id)
        ->latest()
        ->firstOrFail();

    expect($claim->status->value)->toBe('pending');

    // self-approval blocked
    $this->actingAs($claimantUser)
        ->post("/expense-claims/{$claim->id}/approve")
        ->assertForbidden();

    $this->actingAs($approver)
        ->post("/expense-claims/{$claim->id}/approve")
        ->assertRedirect();

    expect($claim->fresh()->status->value)->toBe('approved');

    $this->actingAs($approver)
        ->post("/expense-claims/{$claim->id}/pay", [
            'method' => 'bank_transfer',
            'paid_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    $claim->refresh();
    expect($claim->status->value)->toBe('paid')
        ->and($claim->financial_entry_id)->not->toBeNull();

    $entry = $claim->financialEntry;
    expect($entry->entry_type->value)->toBe('cost')
        ->and($entry->status->value)->toBe('posted')
        ->and((float) $entry->amount)->toBe(25.0);
});

it('creates vendor bill and cost entry when renewing a service with vendor', function () {
    $user = seedFinanceUser([
        'financial_entries.view',
        'financial_entries.create',
        'financial_entries.update',
        'renewals.view',
        'renewals.update',
        'client_services.view',
        'client_services.create',
        'client_services.update',
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $vendor = \App\Domains\Finance\Models\Vendor::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'AWS',
        'code' => 'aws',
        'status' => 'active',
    ]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'name' => 'Managed hosting',
        'cost' => 40,
        'selling_price' => 100,
        'vendor_id' => $vendor->id,
        'provider' => 'AWS',
        'renewal_date' => now()->addDays(3)->toDateString(),
        'billing_cycle' => 'monthly',
        'status' => 'active',
    ]);

    app(\App\Domains\Finance\Actions\SyncRenewalFromClientService::class)->handle($service);
    $renewal = \App\Domains\Finance\Models\Renewal::query()
        ->where('renewable_id', $service->id)
        ->firstOrFail();

    $this->actingAs($user)
        ->post("/renewals/{$renewal->id}/renew")
        ->assertRedirect();

    $bill = \App\Domains\Finance\Models\VendorBill::query()
        ->where('client_service_id', $service->id)
        ->latest()
        ->first();

    expect($bill)->not->toBeNull()
        ->and($bill->vendor_id)->toBe($vendor->id)
        ->and((float) $bill->amount)->toBe(40.0);

    $cost = \App\Domains\Finance\Models\FinancialEntry::query()
        ->where('vendor_bill_id', $bill->id)
        ->where('entry_type', 'cost')
        ->where('status', 'posted')
        ->first();

    expect($cost)->not->toBeNull()
        ->and((float) $cost->amount)->toBe(40.0)
        ->and($cost->vendor_id)->toBe($vendor->id);
});

it('creates an invoice from selected client services', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'selling_price' => 75,
        'name' => 'VPS Basic',
    ]);

    $this->actingAs($user)
        ->post('/invoices/from-services', [
            'client_id' => $client->id,
            'client_service_ids' => [$service->id],
            'issue_date' => now()->toDateString(),
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    expect((float) $invoice->total)->toBe(75.0)
        ->and($invoice->lines()->first()?->client_service_id)->toBe($service->id);
});

it('loads finance reports page for authorized users', function () {
    $user = seedFinanceUser(['finance_reports.view']);

    $this->actingAs($user)
        ->get('/finance/reports')
        ->assertOk();
});

it('denies finance reports without permission', function () {
    $user = seedFinanceUser(['dashboard.view']);

    $this->actingAs($user)
        ->get('/finance/reports')
        ->assertForbidden();
});

it('applies invoice discount when syncing totals', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    (new \App\Domains\Finance\Actions\SeedDefaultDiscountReasons)->handle($user->organization_id);
    $reason = \App\Domains\Finance\Models\DiscountReason::query()
        ->where('organization_id', $user->organization_id)
        ->where('code', 'loyalty')
        ->firstOrFail();

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 25,
            'discount_reason_id' => $reason->id,
            'tax_amount' => 10,
            'notes' => 'With discount',
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    expect((float) $invoice->subtotal)->toBe(100.0)
        ->and($invoice->discount_type->value)->toBe('flat')
        ->and((float) $invoice->discount_value)->toBe(25.0)
        ->and((float) $invoice->discount_amount)->toBe(25.0)
        ->and($invoice->discount_reason_id)->toBe($reason->id)
        ->and((float) $invoice->tax_amount)->toBe(10.0)
        ->and((float) $invoice->total)->toBe(85.0);
});

it('applies percentage invoice discounts', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    (new \App\Domains\Finance\Actions\SeedDefaultDiscountReasons)->handle($user->organization_id);
    $reason = \App\Domains\Finance\Models\DiscountReason::query()
        ->where('organization_id', $user->organization_id)
        ->where('code', 'volume')
        ->firstOrFail();

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'discount_reason_id' => $reason->id,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 200,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    expect($invoice->discount_type->value)->toBe('percentage')
        ->and((float) $invoice->discount_value)->toBe(10.0)
        ->and((float) $invoice->discount_amount)->toBe(20.0)
        ->and((float) $invoice->total)->toBe(180.0);
});

it('adds a convenience fee after discount and before tax', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    (new \App\Domains\Finance\Actions\SeedDefaultDiscountReasons)->handle($user->organization_id);
    $reason = \App\Domains\Finance\Models\DiscountReason::query()
        ->where('organization_id', $user->organization_id)
        ->where('code', 'loyalty')
        ->firstOrFail();

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 20,
            'discount_reason_id' => $reason->id,
            'fee_type' => 'percentage',
            'fee_value' => 2.5,
            'tax_amount' => 5,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 200,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    expect((float) $invoice->subtotal)->toBe(200.0)
        ->and((float) $invoice->discount_amount)->toBe(20.0)
        ->and($invoice->fee_type->value)->toBe('percentage')
        ->and((float) $invoice->fee_value)->toBe(2.5)
        ->and((float) $invoice->fee_amount)->toBe(4.5)
        ->and((float) $invoice->tax_amount)->toBe(5.0)
        ->and((float) $invoice->total)->toBe(189.5);
});

it('stores the selected invoice currency', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 15000,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    expect($invoice->currency)->toBe('LKR')
        ->and((float) $invoice->total)->toBe(15000.0);
});

it('requires a discount reason when discount amount is set', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 10,
            'lines' => [
                [
                    'description' => 'Hosting',
                    'quantity' => 1,
                    'unit_price' => 50,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertSessionHasErrors('discount_reason_id');
});

it('seeds standard discount reasons and allows custom types', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    (new \App\Domains\Finance\Actions\SeedDefaultDiscountReasons)->handle($user->organization_id);

    $this->actingAs($user)
        ->get('/discount-reasons')
        ->assertOk();

    $this->actingAs($user)
        ->post('/discount-reasons', [
            'name' => 'Partner referral',
            'code' => 'partner_referral',
            'description' => 'Discount for partner-referred clients',
            'status' => 'active',
            'sort_order' => 80,
        ])
        ->assertRedirect('/discount-reasons');

    expect(\App\Domains\Finance\Models\DiscountReason::query()
        ->where('organization_id', $user->organization_id)
        ->where('code', 'partner_referral')
        ->exists())->toBeTrue();

    $system = \App\Domains\Finance\Models\DiscountReason::query()
        ->where('organization_id', $user->organization_id)
        ->where('code', 'loyalty')
        ->firstOrFail();

    $this->actingAs($user)
        ->delete("/discount-reasons/{$system->id}")
        ->assertForbidden();
});

it('updates a recurring client service when its invoice is paid', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $startDate = now()->subMonths(2)->toDateString();
    $renewalDate = now()->addDays(5)->toDateString();
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'name' => 'Managed hosting',
        'start_date' => $startDate,
        'renewal_date' => $renewalDate,
        'billing_type' => BillingType::Recurring,
        'billing_cycle' => 'monthly',
        'selling_price' => 100,
        'status' => ClientServiceStatus::Active,
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 1,
                    'unit_price' => 100,
                    'client_service_id' => $service->id,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/pay")->assertRedirect();

    $service->refresh();
    $history = \App\Domains\Catalog\Models\ClientServiceHistory::query()
        ->where('client_service_id', $service->id)
        ->where('invoice_id', $invoice->id)
        ->first();

    expect($service->start_date?->toDateString())->toBe($startDate)
        ->and($service->renewal_date?->toDateString())->toBe(\Carbon\Carbon::parse($renewalDate)->addMonth()->toDateString())
        ->and((float) $service->selling_price)->toBe(100.0)
        ->and($history)->not->toBeNull()
        ->and($history->event)->toBe('renewed')
        ->and((float) $history->selling_price)->toBe(100.0);

    app(\App\Domains\Finance\Actions\ApplyPaidInvoiceToClientServices::class)->handle($invoice->fresh());

    expect(\App\Domains\Catalog\Models\ClientServiceHistory::query()
        ->where('invoice_id', $invoice->id)
        ->where('client_service_id', $service->id)
        ->count())->toBe(1)
        ->and($service->fresh()->renewal_date?->toDateString())
        ->toBe(\Carbon\Carbon::parse($renewalDate)->addMonth()->toDateString());
});

it('uses the invoice line fee and ignores discount convenience fee and tax', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    (new \App\Domains\Finance\Actions\SeedDefaultDiscountReasons)->handle($user->organization_id);
    $reason = \App\Domains\Finance\Models\DiscountReason::query()
        ->where('organization_id', $user->organization_id)
        ->where('code', 'loyalty')
        ->firstOrFail();
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'selling_price' => 100,
        'billing_type' => BillingType::Recurring,
        'billing_cycle' => 'monthly',
        'renewal_date' => now()->addDays(10)->toDateString(),
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 20,
            'discount_reason_id' => $reason->id,
            'fee_type' => 'flat',
            'fee_value' => 4.5,
            'tax_amount' => 5,
            'lines' => [
                [
                    'description' => 'Managed hosting',
                    'quantity' => 2,
                    'unit_price' => 120,
                    'client_service_id' => $service->id,
                ],
                [
                    'description' => 'Setup extra',
                    'quantity' => 1,
                    'unit_price' => 50,
                    'client_service_id' => null,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    expect((float) $invoice->total)->not->toBe(120.0);

    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 40,
            'method' => 'bank_transfer',
            'paid_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    $service->refresh();
    expect((float) $service->selling_price)->toBe(100.0)
        ->and(\App\Domains\Catalog\Models\ClientServiceHistory::query()->where('invoice_id', $invoice->id)->count())->toBe(0);

    $this->actingAs($user)->post("/invoices/{$invoice->id}/pay")->assertRedirect();

    $service->refresh();
    $history = \App\Domains\Catalog\Models\ClientServiceHistory::query()
        ->where('invoice_id', $invoice->id)
        ->where('client_service_id', $service->id)
        ->first();

    expect((float) $service->selling_price)->toBe(120.0)
        ->and($history)->not->toBeNull()
        ->and((float) $history->selling_price)->toBe(120.0);
});

it('records a one-time paid invoice without advancing renewal', function () {
    $user = seedFinanceUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $startDate = now()->subMonth()->toDateString();
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'start_date' => $startDate,
        'renewal_date' => null,
        'billing_type' => BillingType::OneTime,
        'billing_cycle' => null,
        'selling_price' => 80,
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'issue_date' => now()->toDateString(),
            'discount_type' => 'flat',
            'discount_value' => 0,
            'tax_amount' => 0,
            'lines' => [
                [
                    'description' => 'Website build',
                    'quantity' => 1,
                    'unit_price' => 80,
                    'client_service_id' => $service->id,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/pay")->assertRedirect();

    $service->refresh();
    $history = \App\Domains\Catalog\Models\ClientServiceHistory::query()
        ->where('invoice_id', $invoice->id)
        ->first();

    expect($service->start_date?->toDateString())->toBe($startDate)
        ->and($service->renewal_date)->toBeNull()
        ->and($history?->event)->toBe('invoiced');
});

it('does not advance renewal twice when the cycle was already marked renewed', function () {
    $user = seedFinanceUser([
        'invoices.view',
        'invoices.create',
        'invoices.update',
        'renewals.update',
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $renewalDate = now()->addDays(5)->toDateString();
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'renewal_date' => $renewalDate,
        'billing_type' => BillingType::Recurring,
        'billing_cycle' => 'monthly',
        'selling_price' => 90,
        'status' => ClientServiceStatus::Active,
    ]);

    app(\App\Domains\Finance\Actions\SyncRenewalFromClientService::class)->handle($service);
    $renewal = \App\Domains\Finance\Models\Renewal::query()->where('renewable_id', $service->id)->firstOrFail();

    $this->actingAs($user)
        ->post("/renewals/{$renewal->id}/renew", ['create_invoice' => true])
        ->assertRedirect();

    $service->refresh();
    $advanced = \Carbon\Carbon::parse($renewalDate)->addMonth()->toDateString();
    expect($service->renewal_date?->toDateString())->toBe($advanced);

    $invoice = \App\Domains\Finance\Models\Invoice::query()
        ->where('client_id', $client->id)
        ->latest()
        ->firstOrFail();

    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/pay")->assertRedirect();

    $service->refresh();
    expect($service->renewal_date?->toDateString())->toBe($advanced)
        ->and(\App\Domains\Catalog\Models\ClientServiceHistory::query()
            ->where('invoice_id', $invoice->id)
            ->where('event', 'invoiced')
            ->exists())->toBeTrue();
});
