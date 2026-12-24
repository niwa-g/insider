<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Models\Invoice;
use App\Domains\Finance\Models\InvoicePayment;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Platform\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AttachInvoicePaymentAccount
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostLedgerEntry $postLedgerEntry,
    ) {}

    public function handle(Invoice $invoice, InvoicePayment $payment, string $accountId): InvoicePayment
    {
        if ($payment->invoice_id !== $invoice->id) {
            throw new InvalidArgumentException('Payment does not belong to this invoice.');
        }

        if ($payment->money_account_id) {
            throw new InvalidArgumentException('This payment already has an account.');
        }

        $account = MoneyAccount::query()->findOrFail($accountId);

        return DB::transaction(function () use ($invoice, $payment, $account) {
            $old = $payment->toArray();
            $payment->update(['money_account_id' => $account->id]);

            $this->postLedgerEntry->handle($account, LedgerDirection::In, [
                'occurred_on' => $payment->paid_on->toDateString(),
                'amount' => $payment->amount,
                'description' => "Invoice {$invoice->number}",
                'source_type' => 'invoice_payment',
                'source_id' => $payment->id,
                'notes' => $payment->reference,
            ]);

            $fresh = $payment->fresh();
            $this->auditLogger->log('invoice.payment_account_attached', $invoice, $old, $fresh?->toArray());

            return $fresh ?? $payment;
        });
    }
}
