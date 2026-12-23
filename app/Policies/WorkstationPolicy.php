<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workstation;

class WorkstationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('workstations.manage') || $user->can('users.manage');
    }

    public function view(User $user, Workstation $workstation): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Workstation $workstation): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, Workstation $workstation): bool
    {
        return $this->viewAny($user);
    }
}
