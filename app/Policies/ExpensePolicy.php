<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('expenses.manage');
    }

    public function view(User $user, Expense $expense): bool
    {
        return $user->can('expenses.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('expenses.manage');
    }

    public function update(User $user, Expense $expense): bool
    {
        return $user->can('expenses.manage');
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $user->can('expenses.manage');
    }

    public function restore(User $user, Expense $expense): bool
    {
        return $user->can('expenses.manage');
    }

    public function forceDelete(User $user, Expense $expense): bool
    {
        return false;
    }
}
