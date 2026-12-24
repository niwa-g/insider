<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Domains\Finance\Enums\PaymentMethod;
use App\Domains\Finance\Enums\ReimbursementStatus;
use App\Domains\Finance\Enums\VendorBillStatus;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\ReimbursementPayable;
use App\Domains\Finance\Models\VendorBill;
use App\Domains\Finance\Models\VendorBillPayment;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordVendorBillPayment
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostLedgerEntry $postLedgerEntry,
    ) {}

    /** @param  array{amount: float|string, method?: string, paid_on?: string, reference?: ?string, notes?: ?string, money_account_id?: ?string}  $data */
    public function handle(VendorBill $bill, array $data): VendorBillPayment
    {
        if (in_array($bill->status, [VendorBillStatus::Paid, VendorBillStatus::Void], true)) {
            throw new InvalidArgumentException('Payments can only be recorded on open or partial bills.');
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        $balance = $bill->balanceDue();

        if ($amount > $balance + 0.001) {
            throw new InvalidArgumentException("Payment exceeds balance due ({$balance}).");
        }

        $account = $this->resolveAccount($bill->organization_id, $data['money_account_id'] ?? null);

        return DB::transaction(function () use ($bill, $data, $amount, $account) {
            $payment = VendorBillPayment::query()->create([
                'organization_id' => $bill->organization_id,
                'vendor_bill_id' => $bill->id,
                'money_account_id' => $account?->id,
                'amount' => $amount,
                'method' => $data['method'] ?? PaymentMethod::Other->value,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(),
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => Auth::id(),
            ]);

            if ($account) {
                $this->postLedgerEntry->handle($account, LedgerDirection::Out, [
                    'occurred_on' => $payment->paid_on->toDateString(),
                    'amount' => $amount,
                    'description' => "Vendor bill {$bill->number}",
                    'source_type' => 'vendor_bill_payment',
                    'source_id' => $payment->id,
                    'notes' => $data['reference'] ?? null,
                ]);

                $historical = $payment->paid_on->toDateString() < $account->opening_on->toDateString();

                if ($account->type === MoneyAccountType::Personal && ! $historical) {
                    ReimbursementPayable::query()->create([
                        'organization_id' => $bill->organization_id,
                        'user_id' => $account->owner_user_id ?: Auth::id(),
                        'money_account_id' => $account->id,
                        'vendor_bill_id' => $bill->id,
                        'vendor_bill_payment_id' => $payment->id,
                        'amount' => $amount,
                        'currency' => $bill->currency,
                        'status' => ReimbursementStatus::Open,
                        'incurred_on' => $payment->paid_on->toDateString(),
                        'description' => "Personal payment for {$bill->number}",
                    ]);
                }
            }

            $old = $bill->toArray();
            $bill->refresh();

            if ($bill->balanceDue() <= 0) {
                $bill->update([
                    'status' => VendorBillStatus::Paid,
                    'paid_at' => $payment->paid_on->toDateString(),
                ]);
            } else {
                $bill->update(['status' => VendorBillStatus::Partial]);
            }

            $this->auditLogger->log('vendor_bill.payment_recorded', $bill, $old, $bill->fresh()?->toArray());
            ActivityHelper::log('Vendor bill payment recorded', $bill, [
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
            throw new InvalidArgumentException('Choose the account that paid this bill.');
        }

        return null;
    }
}
