<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('doctors.manage');
    }

    public function view(User $user, Doctor $doctor): bool
    {
        return $user->can('doctors.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('doctors.manage');
    }

    public function update(User $user, Doctor $doctor): bool
    {
        return $user->can('doctors.manage');
    }

    public function delete(User $user, Doctor $doctor): bool
    {
        return $user->can('doctors.manage');
    }

    public function restore(User $user, Doctor $doctor): bool
    {
        return $user->can('doctors.manage');
    }

    public function forceDelete(User $user, Doctor $doctor): bool
    {
        return $user->can('doctors.manage');
    }
}
