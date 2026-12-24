<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('patients.view') || $user->roles()->exists();
    }

    public function view(User $user, Patient $patient): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Patient $patient): bool
    {
        return false;
    }

    public function delete(User $user, Patient $patient): bool
    {
        return false;
    }
}
