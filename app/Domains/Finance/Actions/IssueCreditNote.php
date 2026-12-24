<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\CreditNoteKind;
use App\Domains\Finance\Enums\CreditNoteStatus;
use App\Domains\Finance\Enums\FinancialEntryCategory;
use App\Domains\Finance\Enums\FinancialEntryStatus;
use App\Domains\Finance\Enums\FinancialEntryType;
use App\Domains\Finance\Enums\InvoiceStatus;
use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\VendorBillStatus;
use App\Domains\Finance\Models\CreditNote;
use App\Domains\Finance\Models\FinancialEntry;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\VendorBill;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IssueCreditNote
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostLedgerEntry $postLedgerEntry,
        private ApplyPaidInvoiceToClientServices $applyPaidInvoiceToClientServices,
        private PostInvoiceRevenue $postInvoiceRevenue,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function handle(array $data): CreditNote
    {
        return DB::transaction(function () use ($data) {
            $kind = CreditNoteKind::from($data['kind']);
            $amount = round((float) $data['amount'], 2);
            if ($amount <= 0) {
                throw new InvalidArgumentException('Credit note amount must be greater than zero.');
            }

            $invoice = null;
            $bill = null;
            $invoiceWasPaid = false;
            $billWasPaid = false;
            $refundAccount = ! empty($data['money_account_id'])
                ? MoneyAccount::query()->find($data['money_account_id'])
                : null;

            if ($kind === CreditNoteKind::Client) {
                $invoice = Invoice::query()->findOrFail($data['invoice_id']);
                $invoiceWasPaid = $invoice->status === InvoiceStatus::Paid;
                if (in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Void], true)) {
                    throw new InvalidArgumentException('Credit notes can be issued on sent, overdue, or paid invoices.');
                }
                $cap = $invoice->status === InvoiceStatus::Paid
                    ? (float) $invoice->total - $invoice->amountCredited()
                    : $invoice->balanceDue();
                if ($amount > $cap + 0.001) {
                    throw new InvalidArgumentException("Credit exceeds the available amount ({$cap}).");
                }
                if ($invoice->status === InvoiceStatus::Paid && ! $refundAccount) {
                    throw new InvalidArgumentException('Choose the account that refunds this paid invoice.');
                }
            } else {
                $bill = VendorBill::query()->findOrFail($data['vendor_bill_id']);
                $billWasPaid = $bill->status === VendorBillStatus::Paid;
                if ($bill->status === VendorBillStatus::Void) {
                    throw new InvalidArgumentException('Void bills cannot receive credit notes.');
                }
                $cap = $bill->status === VendorBillStatus::Paid
                    ? (float) $bill->amount - $bill->amountCredited()
                    : $bill->balanceDue();
                if ($amount > $cap + 0.001) {
                    throw new InvalidArgumentException("Credit exceeds the available amount ({$cap}).");
                }
                if ($bill->status === VendorBillStatus::Paid && ! $refundAccount) {
                    throw new InvalidArgumentException('Choose the account that receives this vendor refund.');
                }
            }

            $note = CreditNote::query()->create([
                'organization_id' => $data['organization_id'],
                'kind' => $kind,
                'number' => $this->nextNumber($data['organization_id'], $kind),
                'status' => CreditNoteStatus::Applied,
                'client_id' => $invoice?->client_id,
                'vendor_id' => $bill?->vendor_id,
                'invoice_id' => $invoice?->id,
                'vendor_bill_id' => $bill?->id,
                'money_account_id' => $refundAccount?->id,
                'amount' => $amount,
                'currency' => $invoice?->currency ?? $bill?->currency ?? 'LKR',
                'issue_date' => $data['issue_date'] ?? now()->toDateString(),
                'reason' => $data['reason'],
                'notes' => $data['notes'] ?? null,
            ]);

            $entry = $this->postProfitAndLoss($note, $invoice, $bill);
            if ($entry) {
                $note->update(['financial_entry_id' => $entry->id]);
            }

            if ($invoice) {
                $invoice->refresh();
                if ($invoice->balanceDue() <= 0 && $invoice->status !== InvoiceStatus::Paid) {
                    $invoice->update([
                        'status' => InvoiceStatus::Paid,
                        'paid_at' => $note->issue_date?->toDateString() ?? now()->toDateString(),
                    ]);
                    $paid = $invoice->fresh();
                    $this->postInvoiceRevenue->handle($paid);
                    $this->applyPaidInvoiceToClientServices->handle($paid);
                }

                if ($invoiceWasPaid && $refundAccount) {
                    $this->postLedgerEntry->handle($refundAccount, LedgerDirection::Out, [
                        'occurred_on' => $note->issue_date->toDateString(),
                        'amount' => $amount,
                        'description' => "Client refund {$note->number}",
                        'source_type' => 'credit_note',
                        'source_id' => $note->id,
                    ]);
                    $note->update([
                        'status' => CreditNoteStatus::Refunded,
                        'refunded_at' => now(),
                    ]);
                }
            }

            if ($bill) {
                $bill->refresh();
                if ($bill->balanceDue() <= 0 && $bill->status !== VendorBillStatus::Paid) {
                    $bill->update([
                        'status' => VendorBillStatus::Paid,
                        'paid_at' => $note->issue_date?->toDateString() ?? now()->toDateString(),
                    ]);
                }

                if ($billWasPaid && $refundAccount) {
                    $this->postLedgerEntry->handle($refundAccount, LedgerDirection::In, [
                        'occurred_on' => $note->issue_date->toDateString(),
                        'amount' => $amount,
                        'description' => "Vendor refund {$note->number}",
                        'source_type' => 'credit_note',
                        'source_id' => $note->id,
                    ]);
                    $note->update([
                        'status' => CreditNoteStatus::Refunded,
                        'refunded_at' => now(),
                    ]);
                }
            }

            $this->auditLogger->log('credit_note.issued', $note, null, $note->fresh()?->toArray());
            ActivityHelper::log('Credit note issued', $note);

            return $note->fresh();
        });
    }

    private function postProfitAndLoss(CreditNote $note, ?Invoice $invoice, ?VendorBill $bill): ?FinancialEntry
    {
        if ($invoice) {
            $hasRevenue = FinancialEntry::query()
                ->where('invoice_id', $invoice->id)
                ->where('entry_type', FinancialEntryType::Revenue)
                ->where('status', FinancialEntryStatus::Posted)
                ->whereNull('void_of_id')
                ->exists();

            if (! $hasRevenue) {
                return null;
            }

            return FinancialEntry::query()->create([
                'organization_id' => $note->organization_id,
                'client_id' => $invoice->client_id,
                'entry_type' => FinancialEntryType::Revenue,
                'category' => FinancialEntryCategory::Subscription,
                'description' => "Credit note {$note->number}",
                'amount' => -1 * (float) $note->amount,
                'currency' => $note->currency,
                'occurred_on' => $note->issue_date->toDateString(),
                'status' => FinancialEntryStatus::Posted,
                'invoice_id' => $invoice->id,
                'created_by' => Auth::id(),
                'notes' => $note->reason,
            ]);
        }

        if ($bill) {
            return FinancialEntry::query()->create([
                'organization_id' => $note->organization_id,
                'client_id' => $bill->client_id,
                'client_service_id' => $bill->client_service_id,
                'entry_type' => FinancialEntryType::Cost,
                'category' => FinancialEntryCategory::Vendor,
                'vendor' => $bill->vendor?->name,
                'vendor_id' => $bill->vendor_id,
                'vendor_bill_id' => $bill->id,
                'description' => "Credit note {$note->number}",
                'amount' => -1 * (float) $note->amount,
                'currency' => $note->currency,
                'occurred_on' => $note->issue_date->toDateString(),
                'status' => FinancialEntryStatus::Posted,
                'created_by' => Auth::id(),
                'notes' => $note->reason,
            ]);
        }

        return null;
    }

    private function nextNumber(string $organizationId, CreditNoteKind $kind): string
    {
        $prefix = $kind === CreditNoteKind::Client ? 'CN' : 'VC';
        $last = CreditNote::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('kind', $kind)
            ->orderByDesc('number')
            ->value('number');

        $seq = 1;
        if ($last && preg_match('/(\d+)$/', $last, $m)) {
            $seq = (int) $m[1] + 1;
        }

        return sprintf('%s-%04d', $prefix, $seq);
    }
}
