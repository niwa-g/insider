<?php

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Catalog\Models\ServiceType;
use App\Domains\Crm\Models\Client;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Domains\Finance\Models\CreditNote;
use App\Domains\Finance\Models\FinancialEntry;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\ReimbursementPayable;
use App\Domains\Finance\Models\Vendor;
use App\Domains\Finance\Models\VendorBill;
use App\Domains\Identity\Models\Organization;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

function seedCashUser(array $permissions): User
{
    $org = Organization::factory()->create(['currency' => 'LKR']);

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
    }

    $role = Role::findOrCreate('Cash Tester', 'web');
    $role->syncPermissions($permissions);

    $user = User::factory()->create([
        'organization_id' => $org->id,
        'email' => fake()->unique()->safeEmail(),
    ]);
    $user->assignRole($role);
    app()->instance('currentOrganizationId', $org->id);

    return $user;
}

it('splits a vendor bill across client services and posts allocated costs', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'finance_reports.view']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $hosting = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'name' => 'AWS hosting',
    ]);
    $vendor = Vendor::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'AWS',
        'status' => 'active',
    ]);

    $this->actingAs($user)
        ->post('/vendor-bills', [
            'vendor_id' => $vendor->id,
            'description' => 'AWS December',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'lines' => [
                [
                    'description' => 'EC2 hosting',
                    'amount' => 12000,
                    'client_id' => $client->id,
                    'client_service_id' => $hosting->id,
                    'allocation' => 'service',
                    'category' => 'hosting',
                ],
                [
                    'description' => 'Shared backup',
                    'amount' => 1500,
                    'allocation' => 'overhead',
                    'category' => 'hosting',
                ],
            ],
        ])
        ->assertRedirect();

    $bill = VendorBill::query()->where('vendor_id', $vendor->id)->firstOrFail();

    expect((float) $bill->amount)->toBe(13500.0)
        ->and($bill->lines()->count())->toBe(2);

    $costs = FinancialEntry::query()->where('vendor_bill_id', $bill->id)->where('entry_type', 'cost')->get();
    expect($costs)->toHaveCount(2)
        ->and((float) $costs->sum('amount'))->toBe(13500.0)
        ->and($costs->firstWhere('client_service_id', $hosting->id))->not->toBeNull();

    $this->actingAs($user)
        ->get('/finance/reports')
        ->assertOk();
});

it('calculates account balance from the opening value and later ledger rows', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'financial_entries.update', 'invoices.view', 'invoices.create', 'invoices.update']);

    $this->actingAs($user)
        ->post('/money-accounts', [
            'name' => 'Commercial Bank',
            'type' => 'bank',
            'currency' => 'LKR',
            'opening_balance' => 100000,
            'opening_on' => now()->toDateString(),
            'account_number' => '100078gdfgfd5133',
        ])
        ->assertRedirect();

    $account = MoneyAccount::query()->firstOrFail();
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'lines' => [
                ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 4650],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->latest()->firstOrFail();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 4650,
            'method' => 'bank_transfer',
            'paid_on' => now()->toDateString(),
            'money_account_id' => $account->id,
        ])
        ->assertRedirect();

    expect($account->fresh()->currentBalance())->toBe(104650.0);

    $this->actingAs($user)
        ->get("/money-accounts/{$account->id}")
        ->assertOk();
});

it('records a personal vendor payment and settles the reimbursement from the company bank', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'financial_entries.update']);
    $vendor = Vendor::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'AWS',
        'status' => 'active',
    ]);

    $bank = MoneyAccount::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'Company bank',
        'type' => MoneyAccountType::Bank,
        'currency' => 'LKR',
        'opening_balance' => 50000,
        'opening_on' => now()->toDateString(),
        'is_active' => true,
    ]);
    $personal = MoneyAccount::query()->create([
        'organization_id' => $user->organization_id,
        'owner_user_id' => $user->id,
        'name' => 'Director personal',
        'type' => MoneyAccountType::Personal,
        'currency' => 'LKR',
        'opening_balance' => 20000,
        'opening_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->post('/vendor-bills', [
            'vendor_id' => $vendor->id,
            'description' => 'AWS',
            'issue_date' => now()->toDateString(),
            'lines' => [
                ['description' => 'AWS usage', 'amount' => 3000, 'allocation' => 'unallocated'],
            ],
        ])
        ->assertRedirect();

    $bill = VendorBill::query()->firstOrFail();

    $this->actingAs($user)
        ->post("/vendor-bills/{$bill->id}/payments", [
            'amount' => 3000,
            'method' => 'card',
            'paid_on' => now()->toDateString(),
            'money_account_id' => $personal->id,
        ])
        ->assertRedirect();

    expect($personal->fresh()->currentBalance())->toBe(17000.0)
        ->and($bank->fresh()->currentBalance())->toBe(50000.0);

    $payable = ReimbursementPayable::query()->firstOrFail();
    expect($payable->status->value)->toBe('open')
        ->and((float) $payable->amount)->toBe(3000.0);

    $this->actingAs($user)
        ->post("/reimbursements/{$payable->id}/settle", [
            'money_account_id' => $bank->id,
            'settled_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect($payable->fresh()->status->value)->toBe('settled')
        ->and($bank->fresh()->currentBalance())->toBe(47000.0)
        ->and($personal->fresh()->currentBalance())->toBe(20000.0);
});

it('issues a client credit note against a paid invoice and refunds the bank', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'financial_entries.update', 'invoices.view', 'invoices.create', 'invoices.update']);
    $account = MoneyAccount::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'Company bank',
        'type' => MoneyAccountType::Bank,
        'currency' => 'LKR',
        'opening_balance' => 10000,
        'opening_on' => now()->toDateString(),
        'is_active' => true,
    ]);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => now()->toDateString(),
            'lines' => [
                ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 2000],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->latest()->firstOrFail();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 2000,
            'method' => 'bank_transfer',
            'paid_on' => now()->toDateString(),
            'money_account_id' => $account->id,
        ])
        ->assertRedirect();

    $this->actingAs($user)
        ->post('/credit-notes', [
            'kind' => 'client',
            'invoice_id' => $invoice->id,
            'amount' => 500,
            'issue_date' => now()->toDateString(),
            'reason' => 'Service credit',
            'money_account_id' => $account->id,
        ])
        ->assertRedirect();

    $note = CreditNote::query()->firstOrFail();
    expect($note->status->value)->toBe('refunded')
        ->and($account->fresh()->currentBalance())->toBe(11500.0);

    $revenue = (float) FinancialEntry::query()
        ->where('invoice_id', $invoice->id)
        ->where('entry_type', 'revenue')
        ->where('status', 'posted')
        ->sum('amount');

    expect($revenue)->toBe(1500.0);
});

it('uses the payment date for paid_at and posted revenue', function () {
    $user = seedCashUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => '2025-03-01',
            'lines' => [
                ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 4650],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->latest()->firstOrFail();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 4650,
            'method' => 'bank_transfer',
            'paid_on' => '2025-03-10',
        ])
        ->assertRedirect();

    $invoice->refresh();
    $entry = FinancialEntry::query()->where('invoice_id', $invoice->id)->where('entry_type', 'revenue')->firstOrFail();

    expect($invoice->paid_at?->toDateString())->toBe('2025-03-10')
        ->and($entry->occurred_on->toDateString())->toBe('2025-03-10');
});

it('attaches a historical payment to an account without changing the opening balance', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => '2025-03-01',
            'lines' => [
                ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 4650],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->latest()->firstOrFail();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 4650,
            'method' => 'other',
            'paid_on' => '2025-03-10',
        ])
        ->assertRedirect();

    $account = MoneyAccount::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'Company bank',
        'type' => MoneyAccountType::Bank,
        'currency' => 'LKR',
        'opening_balance' => 100000,
        'opening_on' => now()->toDateString(),
        'is_active' => true,
    ]);
    $payment = $invoice->payments()->firstOrFail();

    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments/{$payment->id}/account", [
            'money_account_id' => $account->id,
        ])
        ->assertRedirect();

    expect($payment->fresh()->money_account_id)->toBe($account->id)
        ->and($account->fresh()->currentBalance())->toBe(100000.0)
        ->and((float) $invoice->fresh()->total)->toBe(4650.0)
        ->and($invoice->fresh()->status->value)->toBe('paid');
});

it('does not open a reimbursement for a personal payment dated before opening', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'financial_entries.update']);
    $vendor = Vendor::query()->create([
        'organization_id' => $user->organization_id,
        'name' => 'AWS',
        'status' => 'active',
    ]);
    $personal = MoneyAccount::query()->create([
        'organization_id' => $user->organization_id,
        'owner_user_id' => $user->id,
        'name' => 'Director personal',
        'type' => MoneyAccountType::Personal,
        'currency' => 'LKR',
        'opening_balance' => 20000,
        'opening_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->post('/vendor-bills', [
            'vendor_id' => $vendor->id,
            'description' => 'AWS last year',
            'issue_date' => '2025-03-01',
            'lines' => [
                ['description' => 'AWS usage', 'amount' => 3000, 'allocation' => 'unallocated'],
            ],
        ])
        ->assertRedirect();

    $bill = VendorBill::query()->firstOrFail();
    $this->actingAs($user)
        ->post("/vendor-bills/{$bill->id}/payments", [
            'amount' => 3000,
            'method' => 'card',
            'paid_on' => '2025-03-10',
            'money_account_id' => $personal->id,
        ])
        ->assertRedirect();

    expect(ReimbursementPayable::query()->count())->toBe(0)
        ->and($personal->fresh()->currentBalance())->toBe(20000.0);
});

it('keeps the opening balance and date after an account edit', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create', 'financial_entries.update']);

    $this->actingAs($user)
        ->post('/money-accounts', [
            'name' => 'Commercial Bank',
            'type' => 'bank',
            'currency' => 'LKR',
            'opening_balance' => 100000,
            'opening_on' => '2026-12-25',
        ])
        ->assertRedirect();

    $account = MoneyAccount::query()->firstOrFail();

    $this->actingAs($user)
        ->put("/money-accounts/{$account->id}", [
            'name' => 'Commercial Bank current',
            'type' => 'bank',
            'currency' => 'LKR',
            'opening_balance' => 1,
            'opening_on' => '2020-01-01',
        ])
        ->assertRedirect();

    $account->refresh();
    expect((float) $account->opening_balance)->toBe(100000.0)
        ->and($account->opening_on->toDateString())->toBe('2026-12-25')
        ->and($account->name)->toBe('Commercial Bank current');
});

it('converts report totals into the organization currency', function () {
    $user = seedCashUser(['finance_reports.view', 'financial_entries.view']);
    $user->organization->update(['currency' => 'LKR', 'usd_lkr_rate' => 300]);

    FinancialEntry::query()->create([
        'organization_id' => $user->organization_id,
        'entry_type' => 'revenue',
        'category' => 'subscription',
        'description' => 'USD invoice',
        'amount' => 10,
        'currency' => 'USD',
        'occurred_on' => now()->toDateString(),
        'status' => 'posted',
    ]);

    $totals = app(\App\Domains\Finance\Services\ProfitabilityCalculator::class)
        ->forOrganization($user->organization_id);

    expect($totals['revenue'])->toBe(3000.0);
});

it('marks an invoice paid in full from a personal account when no bank exists', function () {
    $user = seedCashUser(['invoices.view', 'invoices.create', 'invoices.update', 'financial_entries.view']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $personal = MoneyAccount::query()->create([
        'organization_id' => $user->organization_id,
        'owner_user_id' => $user->id,
        'name' => 'Director personal',
        'type' => MoneyAccountType::Personal,
        'currency' => 'LKR',
        'opening_balance' => 20000,
        'opening_on' => now()->toDateString(),
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => now()->toDateString(),
            'lines' => [
                ['description' => 'Hosting', 'quantity' => 1, 'unit_price' => 1500],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->latest()->firstOrFail();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/pay", ['paid_on' => now()->toDateString()])
        ->assertRedirect();

    expect($invoice->fresh()->status->value)->toBe('paid')
        ->and($personal->fresh()->currentBalance())->toBe(21500.0);
});

it('does not change the current service fee when an older invoice is paid', function () {
    $user = seedCashUser(['invoices.view', 'invoices.create', 'invoices.update']);
    $client = Client::factory()->create(['organization_id' => $user->organization_id]);
    $type = ServiceType::factory()->create(['organization_id' => $user->organization_id]);
    $service = ClientService::factory()->create([
        'organization_id' => $user->organization_id,
        'client_id' => $client->id,
        'service_type_id' => $type->id,
        'selling_price' => 4500,
        'billing_type' => 'recurring',
        'billing_cycle' => 'yearly',
        'start_date' => '2026-03-14',
        'renewal_date' => '2028-03-14',
        'status' => 'active',
    ]);
    \App\Domains\Catalog\Models\ClientServiceHistory::query()->create([
        'organization_id' => $user->organization_id,
        'client_service_id' => $service->id,
        'event' => 'renewed',
        'occurred_on' => '2026-12-23',
        'period_start' => '2027-03-14',
        'period_end' => '2028-03-13',
        'currency' => 'LKR',
        'selling_price' => 4500,
    ]);

    $this->actingAs($user)
        ->post('/invoices', [
            'client_id' => $client->id,
            'currency' => 'LKR',
            'issue_date' => '2026-03-14',
            'lines' => [
                [
                    'description' => 'Hosting',
                    'quantity' => 1,
                    'unit_price' => 4000,
                    'client_service_id' => $service->id,
                ],
            ],
        ])
        ->assertRedirect();

    $invoice = Invoice::query()->latest()->firstOrFail();
    $this->actingAs($user)->post("/invoices/{$invoice->id}/send")->assertRedirect();
    $this->actingAs($user)
        ->post("/invoices/{$invoice->id}/payments", [
            'amount' => 4000,
            'method' => 'other',
            'paid_on' => '2026-03-14',
        ])
        ->assertRedirect();

    $service->refresh();
    expect((float) $service->selling_price)->toBe(4500.0)
        ->and($service->renewal_date?->toDateString())->toBe('2028-03-14');
});

it('stores new expense claims in the organization currency', function () {
    $user = seedCashUser(['financial_entries.view', 'financial_entries.create']);

    $this->actingAs($user)
        ->post('/expense-claims', [
            'title' => 'Taxi',
            'category' => 'travel',
            'amount' => 1500,
            'incurred_on' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect(\App\Domains\Finance\Models\ExpenseClaim::query()->firstOrFail()->currency)->toBe('LKR');
});
