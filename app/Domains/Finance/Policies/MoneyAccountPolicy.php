<?php

namespace App\Domains\Finance\Policies;

use App\Domains\Finance\Models\MoneyAccount;
use App\Models\User;

class MoneyAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('financial_entries.view');
    }

    public function view(User $user, MoneyAccount $account): bool
    {
        return $this->viewAny($user)
            && $user->organization_id === $account->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can('financial_entries.create');
    }

    public function update(User $user, MoneyAccount $account): bool
    {
        return $user->can('financial_entries.update')
            && $user->organization_id === $account->organization_id;
    }
}
