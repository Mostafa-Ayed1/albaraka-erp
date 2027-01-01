<?php

namespace App\Policies;

use App\Models\SupplyCompany;
use App\Models\User;

class SupplyCompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('supply_companies.view') || $user->hasRole('owner');
    }

    public function view(User $user, SupplyCompany $supplyCompany): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('supply_companies.manage') || $user->hasRole('owner');
    }

    public function update(User $user, SupplyCompany $supplyCompany): bool
    {
        return $user->can('supply_companies.manage') || $user->hasRole('owner');
    }

    public function delete(User $user, SupplyCompany $supplyCompany): bool
    {
        return ($user->can('supply_companies.manage') || $user->hasRole('owner'))
            && $supplyCompany->balance_piasters === 0;
    }

    public function restore(User $user, SupplyCompany $supplyCompany): bool
    {
        return $user->can('supply_companies.manage') || $user->hasRole('owner');
    }

    public function forceDelete(User $user, SupplyCompany $supplyCompany): bool
    {
        return false;
    }
}
