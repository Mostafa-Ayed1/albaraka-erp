<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('expenses.manage') || $user->roles()->exists();
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $this->viewAny($user)
            && $expense->employee_adjustment_id === null
            && $expense->supply_company_transaction_id === null
            && $expense->appointment_id === null;
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $this->viewAny($user)
            && $expense->appointment_id === null;
    }

    public function restore(User $user, Expense $expense): bool
    {
        return $this->viewAny($user)
            && $expense->employee_adjustment_id === null
            && $expense->supply_company_transaction_id === null;
    }

    public function forceDelete(User $user, Expense $expense): bool
    {
        return false;
    }
}
