<?php

namespace App\Http\Controllers\Finance;

use App\Domains\Finance\Actions\IssueCreditNote;
use App\Domains\Finance\Enums\CreditNoteKind;
use App\Domains\Finance\Enums\InvoiceStatus;
use App\Domains\Finance\Enums\VendorBillStatus;
use App\Domains\Finance\Models\CreditNote;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\VendorBill;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\StoreCreditNoteRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CreditNoteController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', CreditNote::class);

        $notes = CreditNote::query()
            ->with(['client:id,company_name', 'vendor:id,name', 'invoice:id,number', 'vendorBill:id,number'])
            ->latest('issue_date')
            ->paginate(20);

        return Inertia::render('Finance/CreditNotes/Index', [
            'notes' => $notes->through(fn (CreditNote $note) => [
                ...$note->toArray(),
                'kind' => $note->getRawOriginal('kind'),
                'status' => $note->getRawOriginal('status'),
            ]),
            'can' => [
                'create' => $request->user()?->can('create', CreditNote::class) ?? false,
            ],
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', CreditNote::class);

        return Inertia::render('Finance/CreditNotes/Form', [
            'kinds' => CreditNoteKind::options(),
            'invoices' => Invoice::query()
                ->whereIn('status', [InvoiceStatus::Sent, InvoiceStatus::Overdue, InvoiceStatus::Paid])
                ->orderByDesc('issue_date')
                ->get(['id', 'number', 'status', 'total', 'currency', 'client_id']),
            'vendorBills' => VendorBill::query()
                ->whereIn('status', [VendorBillStatus::Open, VendorBillStatus::Partial, VendorBillStatus::Paid])
                ->orderByDesc('issue_date')
                ->get(['id', 'number', 'status', 'amount', 'currency', 'vendor_id']),
            'moneyAccounts' => MoneyAccount::optionsFor(),
        ]);
    }

    public function store(StoreCreditNoteRequest $request, IssueCreditNote $action): RedirectResponse
    {
        $data = $request->validated();
        $data['organization_id'] = $request->user()->organization_id;

        try {
            $note = $action->handle($data);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['credit_note' => $e->getMessage()]);
        }

        return redirect()->route('credit-notes.show', $note)->with('success', 'Credit note issued.');
    }

    public function show(CreditNote $creditNote): Response
    {
        $this->authorize('view', $creditNote);
        $creditNote->load(['client:id,company_name', 'vendor:id,name', 'invoice:id,number', 'vendorBill:id,number', 'moneyAccount:id,name', 'financialEntry:id,description,amount']);

        return Inertia::render('Finance/CreditNotes/Show', [
            'note' => [
                ...$creditNote->toArray(),
                'kind' => $creditNote->getRawOriginal('kind'),
                'status' => $creditNote->getRawOriginal('status'),
            ],
        ]);
    }
}
