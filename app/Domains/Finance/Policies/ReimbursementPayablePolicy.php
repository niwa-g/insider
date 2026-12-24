<?php

namespace App\Domains\Finance\Policies;

use App\Domains\Finance\Models\ReimbursementPayable;
use App\Models\User;

class ReimbursementPayablePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('financial_entries.view');
    }

    public function update(User $user, ReimbursementPayable $payable): bool
    {
        return $user->can('financial_entries.update')
            && $user->organization_id === $payable->organization_id;
    }
}
