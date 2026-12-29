<?php

namespace App\Domains\Crm\Policies;

use App\Domains\Crm\Models\ClientGreeting;
use App\Models\User;

class ClientGreetingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('greetings.view');
    }

    public function view(User $user, ClientGreeting $greeting): bool
    {
        return $user->can('greetings.view')
            && $user->organization_id === $greeting->organization_id;
    }

    public function create(User $user): bool
    {
        return $user->can('greetings.create');
    }

    public function update(User $user, ClientGreeting $greeting): bool
    {
        return $user->can('greetings.update')
            && $user->organization_id === $greeting->organization_id;
    }

    public function delete(User $user, ClientGreeting $greeting): bool
    {
        return $user->can('greetings.delete')
            && $user->organization_id === $greeting->organization_id;
    }
}
