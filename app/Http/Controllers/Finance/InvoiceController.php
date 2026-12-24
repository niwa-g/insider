<?php

namespace App\Http\Controllers\Finance;

use App\Domains\Catalog\Models\ClientService;
use App\Domains\Crm\Models\Client;
use App\Domains\Finance\Actions\AttachInvoicePaymentAccount;
use App\Domains\Finance\Actions\CreateInvoiceFromClientServices;
use App\Domains\Finance\Actions\DeleteInvoice;
use App\Domains\Finance\Actions\GenerateInvoicePdf;
use App\Domains\Finance\Actions\GenerateInvoiceReceiptPdf;
use App\Domains\Finance\Actions\RecordInvoicePayment;
use App\Domains\Finance\Actions\UpdateInvoiceStatus;
use App\Domains\Finance\Actions\UpsertInvoice;
use App\Domains\Finance\Enums\DiscountReasonStatus;
use App\Domains\Finance\Enums\InvoiceStatus;
use App\Domains\Finance\Enums\PaymentMethod;
use App\Domains\Finance\Models\DiscountReason;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\InvoicePayment;
use App\Domains\Finance\Models\MoneyAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\CreateInvoiceFromServicesRequest;
use App\Http\Requests\Finance\RecordInvoicePaymentRequest;
use App\Http\Requests\Finance\UpsertInvoiceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Invoice::class);

        $invoices = Invoice::query()
            ->with('client:id,company_name')
            ->when($request->string('status')->toString(), fn ($q, $s) => $q->where('status', $s))
            ->when($request->string('client_id')->toString(), fn ($q, $id) => $q->where('client_id', $id))
            ->latest('issue_date')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Finance/Invoices/Index', [
            'invoices' => $invoices->through(fn (Invoice $i) => [
                ...$i->toArray(),
                'status' => $i->getRawOriginal('status'),
            ]),
            'filters' => [
                'status' => $request->string('status')->toString(),
                'client_id' => $request->string('client_id')->toString(),
            ],
            'statuses' => InvoiceStatus::options(),
            'clients' => Client::query()->orderBy('company_name')->get(['id', 'company_name']),
            'can' => [
                'create' => $request->user()?->can('invoices.create') ?? false,
                'update' => $request->user()?->can('invoices.update') ?? false,
                'delete' => $request->user()?->can('invoices.delete') ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->authorize('create', Invoice::class);

        return Inertia::render('Finance/Invoices/Form', [
            'invoice' => null,
            'clients' => Client::query()->orderBy('company_name')->get(['id', 'company_name']),
            'clientServices' => ClientService::query()->orderBy('name')->get(['id', 'name', 'client_id', 'selling_price', 'selling_price_base', 'currency']),
            'discountReasons' => $this->activeDiscountReasons(),
            'preselectedClientId' => $request->string('client_id')->toString() ?: null,
            'canManageReasons' => $request->user()?->can('create', DiscountReason::class) ?? false,
        ]);
    }

    public function createFromServices(): Response
    {
        $this->authorize('create', Invoice::class);

        return Inertia::render('Finance/Invoices/FromServices', [
            'clients' => Client::query()->orderBy('company_name')->get(['id', 'company_name']),
            'clientServices' => ClientService::query()
                ->orderBy('name')
                ->get(['id', 'name', 'client_id', 'selling_price', 'selling_price_base', 'currency', 'billing_cycle']),
        ]);
    }

    public function storeFromServices(
        CreateInvoiceFromServicesRequest $request,
        CreateInvoiceFromClientServices $action,
    ): RedirectResponse {
        try {
            $invoice = $action->handle(
                $request->user()->organization_id,
                $request->validated('client_id'),
                $request->validated('client_service_ids'),
                [
                    'issue_date' => $request->validated('issue_date'),
                    'due_date' => $request->validated('due_date'),
                    'notes' => $request->validated('notes'),
                ],
            );
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['client_service_ids' => $e->getMessage()]);
        }

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice created from services.');
    }

    public function store(UpsertInvoiceRequest $request, UpsertInvoice $action): RedirectResponse
    {
        $data = $request->validated();
        $lines = $data['lines'];
        unset($data['lines']);
        $data['organization_id'] = $request->user()->organization_id;
        $data['discount_type'] = $data['discount_type'] ?? 'flat';
        $data['discount_value'] = $data['discount_value'] ?? 0;
        $data['discount_amount'] = 0;
        $data['discount_reason_id'] = ((float) $data['discount_value'] > 0)
            ? ($data['discount_reason_id'] ?? null)
            : null;
        $data['tax_amount'] = $data['tax_amount'] ?? 0;
        $data['fee_type'] = $data['fee_type'] ?? 'flat';
        $data['fee_value'] = $data['fee_value'] ?? 0;
        $data['fee_amount'] = 0;
        $data['currency'] = $data['currency'] ?? 'LKR';
        $invoice = $action->handle(null, $data, $lines);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice created.');
    }

    public function show(Invoice $invoice): Response
    {
        $this->authorize('view', $invoice);
        $invoice->load([
            'client:id,company_name,client_code',
            'lines.clientService:id,name,start_date,end_date,renewal_date,billing_type,billing_cycle',
            'lines.clientService.histories',
            'discountReason:id,name,code',
            'payments.recordedBy:id,name',
            'payments.moneyAccount:id,name',
            'entries' => fn ($q) => $q->latest('occurred_on'),
        ]);

        $amountPaid = $invoice->amountPaid();
        $balanceDue = $invoice->balanceDue();

        return Inertia::render('Finance/Invoices/Show', [
            'invoice' => [
                ...$invoice->toArray(),
                'status' => $invoice->getRawOriginal('status'),
                'discount_type' => $invoice->getRawOriginal('discount_type') ?? 'flat',
                'fee_type' => $invoice->getRawOriginal('fee_type') ?? 'flat',
                'lines' => $invoice->lines->map(function ($line) use ($invoice) {
                    $history = $line->client_service_id
                        ? \App\Domains\Catalog\Models\ClientServiceHistory::query()
                            ->where('invoice_id', $invoice->id)
                            ->where('client_service_id', $line->client_service_id)
                            ->first()
                        : null;
                    $period = $line->clientService?->billedPeriod($history);

                    return [
                        ...$line->toArray(),
                        'period_label' => $period['label'] ?? null,
                        'period_start' => $period['start'] ?? null,
                        'period_end' => $period['end'] ?? null,
                    ];
                })->all(),
                'payments' => $invoice->payments->map(fn ($p) => [
                    ...$p->toArray(),
                    'method' => $p->getRawOriginal('method'),
                    'recorded_by' => $p->recordedBy?->only(['id', 'name']),
                    'account_name' => $p->moneyAccount?->name,
                ])->all(),
                'amount_paid' => $amountPaid,
                'amount_credited' => $invoice->amountCredited(),
                'balance_due' => $balanceDue,
                'revenue_entries' => $invoice->entries
                    ->where('entry_type', \App\Domains\Finance\Enums\FinancialEntryType::Revenue)
                    ->values()
                    ->map(fn ($e) => [
                        'id' => $e->id,
                        'description' => $e->description,
                        'amount' => $e->amount,
                        'status' => $e->getRawOriginal('status'),
                        'occurred_on' => $e->occurred_on?->toDateString(),
                    ])->all(),
            ],
            'paymentMethods' => PaymentMethod::options(),
            'moneyAccounts' => \App\Domains\Finance\Models\MoneyAccount::optionsFor(),
            'statuses' => InvoiceStatus::options(),
            'can' => [
                'update' => request()->user()?->can('update', $invoice) ?? false,
                'delete' => request()->user()?->can('delete', $invoice) ?? false,
            ],
        ]);
    }

    public function edit(Invoice $invoice): Response
    {
        $this->authorize('update', $invoice);
        $invoice->load('lines');

        return Inertia::render('Finance/Invoices/Form', [
            'invoice' => [
                ...$invoice->toArray(),
                'status' => $invoice->getRawOriginal('status'),
                'discount_type' => $invoice->getRawOriginal('discount_type') ?? 'flat',
                'fee_type' => $invoice->getRawOriginal('fee_type') ?? 'flat',
                'lines' => $invoice->lines->map(fn ($l) => [
                    'description' => $l->description,
                    'quantity' => $l->quantity,
                    'unit_price' => $l->unit_price,
                    'client_service_id' => $l->client_service_id,
                ])->all(),
            ],
            'clients' => Client::query()->orderBy('company_name')->get(['id', 'company_name']),
            'clientServices' => ClientService::query()->orderBy('name')->get(['id', 'name', 'client_id', 'selling_price', 'selling_price_base', 'currency']),
            'discountReasons' => $this->activeDiscountReasons(),
            'preselectedClientId' => null,
            'canManageReasons' => request()->user()?->can('create', DiscountReason::class) ?? false,
        ]);
    }

    public function update(UpsertInvoiceRequest $request, Invoice $invoice, UpsertInvoice $action): RedirectResponse
    {
        $data = $request->validated();
        $lines = $data['lines'];
        unset($data['lines']);
        $data['discount_type'] = $data['discount_type'] ?? 'flat';
        $data['discount_value'] = $data['discount_value'] ?? 0;
        $data['discount_reason_id'] = ((float) $data['discount_value'] > 0)
            ? ($data['discount_reason_id'] ?? null)
            : null;
        $data['tax_amount'] = $data['tax_amount'] ?? 0;
        $data['fee_type'] = $data['fee_type'] ?? 'flat';
        $data['fee_value'] = $data['fee_value'] ?? 0;
        $action->handle($invoice, $data, $lines);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice updated.');
    }

    public function destroy(Invoice $invoice, DeleteInvoice $action): RedirectResponse
    {
        $this->authorize('delete', $invoice);
        $action->handle($invoice);

        return redirect()->route('invoices.index')->with('success', 'Invoice deleted.');
    }

    public function pdf(Invoice $invoice, GenerateInvoicePdf $action): HttpResponse
    {
        $this->authorize('view', $invoice);

        return $action->handle($invoice);
    }

    public function receipt(Invoice $invoice, GenerateInvoiceReceiptPdf $action): HttpResponse|RedirectResponse
    {
        $this->authorize('view', $invoice);

        try {
            return $action->handle($invoice);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['receipt' => $e->getMessage()]);
        }
    }

    public function send(Invoice $invoice, UpdateInvoiceStatus $action): RedirectResponse
    {
        $this->authorize('update', $invoice);
        $action->handle($invoice, InvoiceStatus::Sent);

        return back()->with('success', 'Invoice marked as sent.');
    }

    public function pay(Request $request, Invoice $invoice, RecordInvoicePayment $action): RedirectResponse
    {
        $this->authorize('update', $invoice);

        $balance = $invoice->balanceDue();
        if ($balance <= 0) {
            return back()->withErrors(['payment' => 'Invoice has no remaining balance.']);
        }

        $data = $request->validate([
            'paid_on' => ['nullable', 'date'],
            'money_account_id' => ['nullable', 'ulid', 'exists:money_accounts,id'],
        ]);

        try {
            $action->handle($invoice, [
                'amount' => $balance,
                'method' => PaymentMethod::Other->value,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'notes' => 'Marked paid in full',
                'money_account_id' => $data['money_account_id'] ?? MoneyAccount::defaultPayAccountId($invoice->organization_id),
            ]);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return back()->with('success', 'Invoice marked as paid. Revenue posted and receipt available.');
    }

    public function recordPayment(
        RecordInvoicePaymentRequest $request,
        Invoice $invoice,
        RecordInvoicePayment $action,
    ): RedirectResponse {
        try {
            $action->handle($invoice, $request->validated());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        $invoice->refresh();
        $message = $invoice->status === InvoiceStatus::Paid
            ? 'Payment recorded. Invoice paid in full — revenue posted.'
            : 'Payment recorded.';

        return back()->with('success', $message);
    }

    public function attachPaymentAccount(
        Request $request,
        Invoice $invoice,
        InvoicePayment $payment,
        AttachInvoicePaymentAccount $action,
    ): RedirectResponse {
        $this->authorize('update', $invoice);
        $data = $request->validate([
            'money_account_id' => ['required', 'ulid', 'exists:money_accounts,id'],
        ]);

        try {
            $action->handle($invoice, $payment, $data['money_account_id']);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['payment' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment account attached.');
    }

    public function void(Invoice $invoice, UpdateInvoiceStatus $action): RedirectResponse
    {
        $this->authorize('update', $invoice);
        $action->handle($invoice, InvoiceStatus::Void);

        return back()->with('success', 'Invoice voided.');
    }

    /** @return \Illuminate\Support\Collection<int, array{id: string, name: string, code: string}> */
    private function activeDiscountReasons()
    {
        return DiscountReason::query()
            ->where('status', DiscountReasonStatus::Active)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'code']);
    }
}
