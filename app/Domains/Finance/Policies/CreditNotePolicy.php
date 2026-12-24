<?php

namespace App\Domains\Finance\Policies;

use App\Domains\Finance\Models\CreditNote;
use App\Models\User;

class CreditNotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('financial_entries.view');
    }

    public function view(User $user, CreditNote $note): bool
    {
        return $this->viewAny($user)
            && $user->organization_id === $note->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can('financial_entries.create');
    }

    public function update(User $user, CreditNote $note): bool
    {
        return $user->can('financial_entries.update')
            && $user->organization_id === $note->organization_id;
    }
}
