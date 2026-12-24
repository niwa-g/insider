<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\InvoiceStatus;
use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\PaymentMethod;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\InvoicePayment;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordInvoicePayment
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostInvoiceRevenue $postInvoiceRevenue,
        private ApplyPaidInvoiceToClientServices $applyPaidInvoiceToClientServices,
        private PostLedgerEntry $postLedgerEntry,
    ) {}

    /** @param  array{amount: float|string, method?: string, paid_on?: string, reference?: ?string, notes?: ?string, money_account_id?: ?string}  $data */
    public function handle(Invoice $invoice, array $data): InvoicePayment
    {
        if (in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Void], true)) {
            throw new InvalidArgumentException('Payments can only be recorded on sent, overdue, or paid invoices.');
        }

        if ($invoice->status === InvoiceStatus::Paid && $invoice->balanceDue() <= 0) {
            throw new InvalidArgumentException('This invoice is already paid. Attach an account to an existing payment instead.');
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        $balance = $invoice->balanceDue();

        if ($amount > $balance + 0.001) {
            throw new InvalidArgumentException("Payment exceeds balance due ({$balance}).");
        }

        $account = $this->resolveAccount($invoice->organization_id, $data['money_account_id'] ?? null);
        $paidOn = $data['paid_on'] ?? now()->toDateString();

        return DB::transaction(function () use ($invoice, $data, $amount, $account, $paidOn) {
            $payment = InvoicePayment::query()->create([
                'organization_id' => $invoice->organization_id,
                'invoice_id' => $invoice->id,
                'money_account_id' => $account?->id,
                'amount' => $amount,
                'method' => $data['method'] ?? PaymentMethod::Other->value,
                'paid_on' => $paidOn,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => Auth::id(),
            ]);

            if ($account) {
                $this->postLedgerEntry->handle($account, LedgerDirection::In, [
                    'occurred_on' => $payment->paid_on->toDateString(),
                    'amount' => $amount,
                    'description' => "Invoice {$invoice->number}",
                    'source_type' => 'invoice_payment',
                    'source_id' => $payment->id,
                    'notes' => $data['reference'] ?? null,
                ]);
            }

            $old = $invoice->toArray();
            $invoice->refresh();

            if ($invoice->balanceDue() <= 0) {
                $invoice->update([
                    'status' => InvoiceStatus::Paid,
                    'paid_at' => $paidOn,
                ]);
                $paid = $invoice->fresh();
                $this->postInvoiceRevenue->handle($paid);
                $this->applyPaidInvoiceToClientServices->handle($paid);
            }

            $this->auditLogger->log('invoice.payment_recorded', $invoice, $old, $invoice->fresh()?->toArray());
            ActivityHelper::log('Invoice payment recorded', $invoice, [
                'payment_id' => $payment->id,
                'amount' => $amount,
            ]);

            return $payment;
        });
    }

    private function resolveAccount(string $organizationId, ?string $accountId): ?MoneyAccount
    {
        if ($accountId) {
            return MoneyAccount::query()->findOrFail($accountId);
        }

        if (MoneyAccount::hasActive($organizationId)) {
            throw new InvalidArgumentException('Choose the account that received this payment.');
        }

        return null;
    }
}
