<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Enums\MoneyAccountType;
use App\Domains\Finance\Enums\ReimbursementStatus;
use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Finance\Models\ReimbursementPayable;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SettleReimbursement
{
    public function __construct(
        private AuditLogger $auditLogger,
        private PostLedgerEntry $postLedgerEntry,
    ) {}

    /** @param  array{money_account_id: string, settled_on?: string}  $data */
    public function handle(ReimbursementPayable $payable, array $data): ReimbursementPayable
    {
        if ($payable->status !== ReimbursementStatus::Open) {
            throw new InvalidArgumentException('Only open reimbursements can be settled.');
        }

        $from = MoneyAccount::query()->findOrFail($data['money_account_id']);
        if ($from->type === MoneyAccountType::Personal) {
            throw new InvalidArgumentException('Settle reimbursements from a company account.');
        }

        return DB::transaction(function () use ($payable, $data, $from) {
            $settledOn = $data['settled_on'] ?? now()->toDateString();
            $old = $payable->toArray();

            $this->postLedgerEntry->handle($from, LedgerDirection::Out, [
                'occurred_on' => $settledOn,
                'amount' => $payable->amount,
                'description' => "Reimbursement: {$payable->description}",
                'source_type' => 'reimbursement_payable',
                'source_id' => $payable->id,
                'counterpart_account_id' => $payable->money_account_id,
            ]);

            if ($payable->money_account_id) {
                $personal = MoneyAccount::query()->find($payable->money_account_id);
                if ($personal) {
                    $this->postLedgerEntry->handle($personal, LedgerDirection::In, [
                        'occurred_on' => $settledOn,
                        'amount' => $payable->amount,
                        'description' => "Reimbursed: {$payable->description}",
                        'source_type' => 'reimbursement_payable',
                        'source_id' => $payable->id,
                        'counterpart_account_id' => $from->id,
                    ]);
                }
            }

            $payable->update([
                'status' => ReimbursementStatus::Settled,
                'settled_on' => $settledOn,
                'settled_from_account_id' => $from->id,
            ]);

            $fresh = $payable->fresh();
            $this->auditLogger->log('reimbursement.settled', $payable, $old, $fresh?->toArray());
            ActivityHelper::log('Reimbursement settled', $payable);

            return $fresh ?? $payable;
        });
    }
}
