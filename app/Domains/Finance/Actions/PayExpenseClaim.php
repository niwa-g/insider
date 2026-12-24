<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\ExpenseClaimStatus;
use App\Domains\Finance\Enums\FinancialEntryStatus;
use App\Domains\Finance\Enums\FinancialEntryType;
use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Models\ExpenseClaim;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayExpenseClaim
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostLedgerEntry $postLedgerEntry,
    ) {}

    /** @param  array{method: string, paid_on: string, paid_from_account_id?: ?string}  $data */
    public function handle(ExpenseClaim $claim, array $data): ExpenseClaim
    {
        if ($claim->status !== ExpenseClaimStatus::Approved) {
            throw new InvalidArgumentException('Only approved claims can be paid.');
        }

        $account = null;
        if (! empty($data['paid_from_account_id'])) {
            $account = MoneyAccount::query()->findOrFail($data['paid_from_account_id']);
        } elseif (MoneyAccount::hasActive($claim->organization_id)) {
            throw new InvalidArgumentException('Choose the company account that pays this reimbursement.');
        }

        return DB::transaction(function () use ($claim, $data, $account) {
            $category = \App\Domains\Finance\Enums\ExpenseCategory::from($claim->getRawOriginal('category'));

            $entry = \App\Domains\Finance\Models\FinancialEntry::query()->create([
                'organization_id' => $claim->organization_id,
                'client_id' => $claim->client_id,
                'client_service_id' => $claim->client_service_id,
                'entry_type' => FinancialEntryType::Cost,
                'category' => $category->costCategory(),
                'description' => "Reimbursement: {$claim->title}",
                'amount' => $claim->amount,
                'currency' => $claim->currency ?: ($claim->organization?->currency ?: 'LKR'),
                'occurred_on' => $data['paid_on'],
                'status' => FinancialEntryStatus::Posted,
                'created_by' => Auth::id(),
                'notes' => $claim->description
                    ? "Expense claim: {$claim->description}"
                    : 'Paid via expense claim.',
            ]);

            if ($account) {
                $this->postLedgerEntry->handle($account, LedgerDirection::Out, [
                    'occurred_on' => $data['paid_on'],
                    'amount' => $claim->amount,
                    'description' => "Expense claim: {$claim->title}",
                    'source_type' => 'expense_claim',
                    'source_id' => $claim->id,
                ]);
            }

            $old = $claim->toArray();
            $claim->update([
                'status' => ExpenseClaimStatus::Paid,
                'payment_method' => $data['method'],
                'paid_on' => $data['paid_on'],
                'paid_from_account_id' => $account?->id,
                'financial_entry_id' => $entry->id,
            ]);

            $fresh = $claim->fresh();
            $this->auditLogger->log('expense_claim.paid', $claim, $old, $fresh?->toArray());
            ActivityHelper::log('Expense claim paid', $claim, ['financial_entry_id' => $entry->id]);

            return $fresh ?? $claim;
        });
    }
}
