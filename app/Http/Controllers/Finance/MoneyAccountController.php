<?php

namespace App\Http\Controllers\Finance;

use App\Domains\Finance\Actions\PostLedgerEntry;
use App\Domains\Finance\Actions\UpsertMoneyAccount;
use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Domains\Finance\Models\LedgerEntry;
use App\Domains\Finance\Models\MoneyAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\UpsertMoneyAccountRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MoneyAccountController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', MoneyAccount::class);

        $accounts = MoneyAccount::query()
            ->with('owner:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (MoneyAccount $account) => [
                ...$account->toArray(),
                'type' => $account->getRawOriginal('type'),
                'balance' => $account->currentBalance(),
            ]);

        return Inertia::render('Finance/Accounts/Index', [
            'accounts' => $accounts,
            'can' => [
                'create' => $request->user()?->can('create', MoneyAccount::class) ?? false,
                'update' => $request->user()?->can('financial_entries.update') ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', MoneyAccount::class);
        $org = $request->user()?->organization;

        return Inertia::render('Finance/Accounts/Form', [
            'account' => null,
            'types' => MoneyAccountType::options(),
            'users' => User::query()->where('organization_id', $request->user()->organization_id)->orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'currency' => $org?->currency ?: 'LKR',
                'bank_name' => $org?->bank_name,
                'account_name' => $org?->bank_account_name,
                'account_number' => $org?->bank_account_number,
                'branch' => $org?->bank_branch,
                'opening_on' => now()->toDateString(),
            ],
        ]);
    }

    public function store(UpsertMoneyAccountRequest $request, UpsertMoneyAccount $action): RedirectResponse
    {
        $data = $request->validated();
        $data['organization_id'] = $request->user()->organization_id;
        $data['is_active'] = $data['is_active'] ?? true;
        $account = $action->handle(null, $data);

        return redirect()->route('money-accounts.show', $account)->with('success', 'Account created. Balance starts from the opening value.');
    }

    public function show(MoneyAccount $moneyAccount): Response
    {
        $this->authorize('view', $moneyAccount);
        $moneyAccount->load('owner:id,name');

        $running = (float) $moneyAccount->opening_balance;
        $rows = [[
            'id' => 'opening',
            'occurred_on' => $moneyAccount->opening_on?->toDateString(),
            'description' => 'Opening balance',
            'in' => (float) $moneyAccount->opening_balance >= 0 ? (float) $moneyAccount->opening_balance : 0,
            'out' => (float) $moneyAccount->opening_balance < 0 ? abs((float) $moneyAccount->opening_balance) : 0,
            'balance' => $running,
        ]];

        $entries = LedgerEntry::query()
            ->where('money_account_id', $moneyAccount->id)
            ->whereDate('occurred_on', '>=', $moneyAccount->opening_on)
            ->orderBy('occurred_on')
            ->orderBy('created_at')
            ->get();

        foreach ($entries as $entry) {
            $in = $entry->direction === LedgerDirection::In ? (float) $entry->amount : 0;
            $out = $entry->direction === LedgerDirection::Out ? (float) $entry->amount : 0;
            $running = round($running + $in - $out, 2);
            $rows[] = [
                'id' => $entry->id,
                'occurred_on' => $entry->occurred_on?->toDateString(),
                'description' => $entry->description,
                'in' => $in,
                'out' => $out,
                'balance' => $running,
            ];
        }

        return Inertia::render('Finance/Accounts/Show', [
            'account' => [
                ...$moneyAccount->toArray(),
                'type' => $moneyAccount->getRawOriginal('type'),
                'balance' => $moneyAccount->currentBalance(),
            ],
            'ledger' => $rows,
            'can' => [
                'update' => request()->user()?->can('update', $moneyAccount) ?? false,
            ],
        ]);
    }

    public function edit(Request $request, MoneyAccount $moneyAccount): Response
    {
        $this->authorize('update', $moneyAccount);

        return Inertia::render('Finance/Accounts/Form', [
            'account' => [
                ...$moneyAccount->toArray(),
                'type' => $moneyAccount->getRawOriginal('type'),
            ],
            'types' => MoneyAccountType::options(),
            'users' => User::query()->where('organization_id', $request->user()->organization_id)->orderBy('name')->get(['id', 'name']),
            'defaults' => [
                'currency' => $moneyAccount->currency,
                'opening_on' => $moneyAccount->opening_on?->toDateString(),
            ],
        ]);
    }

    public function update(UpsertMoneyAccountRequest $request, MoneyAccount $moneyAccount, UpsertMoneyAccount $action): RedirectResponse
    {
        $action->handle($moneyAccount, $request->validated());

        return redirect()->route('money-accounts.show', $moneyAccount)->with('success', 'Account updated.');
    }

    public function adjust(Request $request, MoneyAccount $moneyAccount, PostLedgerEntry $action): RedirectResponse
    {
        $this->authorize('update', $moneyAccount);
        $data = $request->validate([
            'direction' => ['required', 'in:in,out'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'occurred_on' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
        ]);

        $action->handle($moneyAccount, LedgerDirection::from($data['direction']), [
            'occurred_on' => $data['occurred_on'],
            'amount' => $data['amount'],
            'description' => $data['description'],
            'source_type' => 'adjustment',
        ]);

        return back()->with('success', 'Ledger adjustment recorded.');
    }
}
