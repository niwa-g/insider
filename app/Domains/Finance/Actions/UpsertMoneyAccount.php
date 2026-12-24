<?php

namespace App\Domains\Finance\Actions;

use App\Domains\Finance\Models\MoneyAccount;
use App\Domains\Platform\Services\AuditLogger;
use App\Support\ActivityHelper;
use Illuminate\Support\Facades\DB;

class UpsertMoneyAccount
{
    public function __construct(private AuditLogger $auditLogger) {}

    /** @param  array<string, mixed>  $data */
    public function handle(?MoneyAccount $account, array $data): MoneyAccount
    {
        return DB::transaction(function () use ($account, $data) {
            if ($account === null) {
                $account = MoneyAccount::query()->create($data);
                $this->auditLogger->log('money_account.created', $account, null, $account->toArray());
                ActivityHelper::log('Money account created', $account);

                return $account;
            }

            unset($data['opening_balance'], $data['opening_on']);

            $old = $account->toArray();
            $account->update($data);
            $fresh = $account->fresh();
            $this->auditLogger->log('money_account.updated', $account, $old, $fresh?->toArray());
            ActivityHelper::log('Money account updated', $account);

            return $fresh ?? $account;
        });
    }
}
