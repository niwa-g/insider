<?php

namespace App\Http\Controllers\Finance;

use App\Domains\Finance\Actions\SettleReimbursement;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Domains\Finance\Enums\ReimbursementStatus;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\ReimbursementPayable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\SettleReimbursementRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReimbursementController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', ReimbursementPayable::class);

        $payables = ReimbursementPayable::query()
            ->with(['user:id,name', 'account:id,name', 'vendorBill:id,number'])
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->latest('incurred_on')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Finance/Reimbursements/Index', [
            'payables' => $payables->through(fn (ReimbursementPayable $payable) => [
                ...$payable->toArray(),
                'status' => $payable->getRawOriginal('status'),
            ]),
            'filters' => ['status' => $request->string('status')->toString()],
            'companyAccounts' => collect(MoneyAccount::optionsFor())
                ->reject(fn ($account) => $account['type'] === MoneyAccountType::Personal->value)
                ->values()
                ->all(),
            'openTotal' => (float) ReimbursementPayable::query()->where('status', ReimbursementStatus::Open)->sum('amount'),
            'can' => [
                'settle' => $request->user()?->can('financial_entries.update') ?? false,
            ],
        ]);
    }

    public function settle(
        SettleReimbursementRequest $request,
        ReimbursementPayable $reimbursementPayable,
        SettleReimbursement $action,
    ): RedirectResponse {
        try {
            $action->handle($reimbursementPayable, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['reimbursement' => $e->getMessage()]);
        }

        return back()->with('success', 'Reimbursement settled from the company account.');
    }
}
