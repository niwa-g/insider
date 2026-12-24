<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Domains\Finance\Enums\ReimbursementStatus;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\ReimbursementPayable;
use App\Domains\Finance\Models\VendorBill;
use App\Domains\Finance\Models\VendorBillPayment;
use App\Domains\Platform\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AttachVendorBillPaymentAccount
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostLedgerEntry $postLedgerEntry,
    ) {}

    public function handle(VendorBill $bill, VendorBillPayment $payment, string $accountId): VendorBillPayment
    {
        if ($payment->vendor_bill_id !== $bill->id) {
            throw new InvalidArgumentException('Payment does not belong to this bill.');
        }

        if ($payment->money_account_id) {
            throw new InvalidArgumentException('This payment already has an account.');
        }

        $account = MoneyAccount::query()->findOrFail($accountId);

        return DB::transaction(function () use ($bill, $payment, $account) {
            $old = $payment->toArray();
            $payment->update(['money_account_id' => $account->id]);

            $this->postLedgerEntry->handle($account, LedgerDirection::Out, [
                'occurred_on' => $payment->paid_on->toDateString(),
                'amount' => $payment->amount,
                'description' => "Vendor bill {$bill->number}",
                'source_type' => 'vendor_bill_payment',
                'source_id' => $payment->id,
                'notes' => $payment->reference,
            ]);

            $historical = $payment->paid_on->toDateString() < $account->opening_on->toDateString();

            if ($account->type === MoneyAccountType::Personal && ! $historical) {
                ReimbursementPayable::query()->create([
                    'organization_id' => $bill->organization_id,
                    'user_id' => $account->owner_user_id ?: Auth::id(),
                    'money_account_id' => $account->id,
                    'vendor_bill_id' => $bill->id,
                    'vendor_bill_payment_id' => $payment->id,
                    'amount' => $payment->amount,
                    'currency' => $bill->currency,
                    'status' => ReimbursementStatus::Open,
                    'incurred_on' => $payment->paid_on->toDateString(),
                    'description' => "Personal payment for {$bill->number}",
                ]);
            }

            $fresh = $payment->fresh();
            $this->auditLogger->log('vendor_bill.payment_account_attached', $bill, $old, $fresh?->toArray());

            return $fresh ?? $payment;
        });
    }
}
