<?php

namespace App\Filament\Resources\EmployeePayrolls\Pages;

use App\Filament\Resources\EmployeePayrolls\Actions\PayrollActions;
use App\Filament\Resources\EmployeePayrolls\EmployeePayrollResource;
use Filament\Resources\Pages\ViewRecord;

class ViewEmployeePayroll extends ViewRecord
{
    protected static string $resource = EmployeePayrollResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PayrollActions::addAdvance(),
            PayrollActions::addPenalty(),
            PayrollActions::addBonus(),
            PayrollActions::settle(),
        ];
    }
}
