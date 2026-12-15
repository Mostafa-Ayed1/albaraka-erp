<?php

namespace App\Policies;

use App\Models\EmployeePayroll;
use App\Models\User;

class EmployeePayrollPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('payroll.view');
    }

    public function view(User $user, EmployeePayroll $payroll): bool
    {
        return $user->can('payroll.view');
    }

    public function create(User $user): bool
    {
        return $user->can('payroll.manage');
    }

    public function update(User $user, EmployeePayroll $payroll): bool
    {
        return $user->can('payroll.manage');
    }

    public function delete(User $user, EmployeePayroll $payroll): bool
    {
        return false;
    }
}
