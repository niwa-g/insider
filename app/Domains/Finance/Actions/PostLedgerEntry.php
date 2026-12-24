<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Enums\LedgerDirection;
use App\Domains\Finance\Models\LedgerEntry;
use App\Domains\Finance\Models\MoneyAccount;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class PostLedgerEntry
{
    /** @param  array{occurred_on?: string, description: string, amount: float|string, source_type?: ?string, source_id?: ?string, counterpart_account_id?: ?string, notes?: ?string}  $data */
    public function handle(MoneyAccount $account, LedgerDirection $direction, array $data): ?LedgerEntry
    {
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            throw new InvalidArgumentException('Ledger amount must be greater than zero.');
        }

        $occurredOn = $data['occurred_on'] ?? now()->toDateString();
        if ($occurredOn < $account->opening_on->toDateString()) {
            return null;
        }

        if (! empty($data['source_type']) && ! empty($data['source_id'])) {
            $existing = LedgerEntry::query()
                ->where('money_account_id', $account->id)
                ->where('source_type', $data['source_type'])
                ->where('source_id', $data['source_id'])
                ->where('direction', $direction)
                ->first();

            if ($existing) {
                return $existing;
            }
        }

        return LedgerEntry::query()->create([
            'organization_id' => $account->organization_id,
            'money_account_id' => $account->id,
            'occurred_on' => $occurredOn,
            'direction' => $direction,
            'amount' => $amount,
            'currency' => $account->currency,
            'description' => $data['description'],
            'source_type' => $data['source_type'] ?? null,
            'source_id' => $data['source_id'] ?? null,
            'counterpart_account_id' => $data['counterpart_account_id'] ?? null,
            'created_by' => Auth::id(),
            'notes' => $data['notes'] ?? null,
        ]);
    }
}
