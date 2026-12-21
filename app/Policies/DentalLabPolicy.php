<?php

namespace App\Policies;

use App\Models\DentalLab;
use App\Models\User;

class DentalLabPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('dental_labs.view');
    }

    public function view(User $user, DentalLab $dentalLab): bool
    {
        return $user->can('dental_labs.view');
    }

    public function create(User $user): bool
    {
        return $user->can('dental_labs.manage');
    }

    public function update(User $user, DentalLab $dentalLab): bool
    {
        return $user->can('dental_labs.manage');
    }

    public function delete(User $user, DentalLab $dentalLab): bool
    {
        return $user->can('dental_labs.manage') && $dentalLab->balance_piasters === 0;
    }

    public function restore(User $user, DentalLab $dentalLab): bool
    {
        return $user->can('dental_labs.manage');
    }

    public function forceDelete(User $user, DentalLab $dentalLab): bool
    {
        return false;
    }
}
