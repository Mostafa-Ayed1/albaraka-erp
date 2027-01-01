<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\Employee;
use App\Models\EmployeeAdjustment;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\User;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Livewire\Livewire;

test('expenses resource is visible to all roles and offers petty cash and employee advances', function (): void {
    $today = Carbon::now('Africa/Cairo')->toDateString();
    $month = Carbon::now('Africa/Cairo')->format('Y-m');

    $reception = User::factory()->create(['name' => 'موظف استقبال']);
    $reception->assignRole('reception');

    $employee = Employee::query()->create([
        'name' => 'سارة ممرضة',
        'job_title' => 'تمريض',
        'base_salary_piasters' => 300000, // 3,000 EGP
        'is_active' => true,
    ]);

    $this->actingAs($reception);
    expect(ExpenseResource::canViewAny())->toBeTrue()
        ->and($reception->can('create', Expense::class))->toBeTrue();

    // Form exposes PettyCash, EmployeeAdvance, and Supplies (SupplyCompany payment) options for new records
    $component = Livewire::test(CreateExpense::class);
    $categoryOptions = $component->instance()->form->getFlatFields()['category']->getOptions();
    expect(array_keys($categoryOptions))->toBe([
        ExpenseCategory::PettyCash->value,
        ExpenseCategory::EmployeeAdvance->value,
        ExpenseCategory::Supplies->value,
    ]);

    // 1. Petty cash expense
    $component->fillForm([
            'category' => ExpenseCategory::PettyCash->value,
            'title' => 'أدوات نظافة وضيافة',
            'amount_piasters' => '150',
            'expense_date' => $today,
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    // 2. Employee advance from Expenses -> creates linked EmployeeAdjustment & deducts payroll without double counting
    Livewire::test(CreateExpense::class)
        ->fillForm([
            'category' => ExpenseCategory::EmployeeAdvance->value,
            'employee_id' => $employee->id,
            'title' => 'سلفة شخصية',
            'amount_piasters' => '500',
            'expense_date' => $today,
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $advanceExpense = Expense::query()->where('category', ExpenseCategory::EmployeeAdvance->value)->firstOrFail();
    expect($advanceExpense->employee_id)->toBe($employee->id)
        ->and($advanceExpense->employee_adjustment_id)->not->toBeNull()
        ->and(EmployeeAdjustment::query()->whereKey($advanceExpense->employee_adjustment_id)->exists())->toBeTrue();

    $payroll = EmployeePayroll::query()
        ->where('employee_id', $employee->id)
        ->where('month', $month)
        ->firstOrFail();
    expect($payroll->advances_piasters)->toBe(50000)
        ->and($payroll->net_salary_piasters)->toBe(250000);

    // Report counts Petty Cash in total_expenses (150) and Advance ONCE in advances_piasters (500)
    $report = app(FinancialReportService::class)->summarize($today, $today);
    expect($report['expenses']['total_expenses_piasters'])->toBe(15000)
        ->and($report['payroll']['advances_piasters'])->toBe(50000)
        ->and($report['net']['total_outflows_piasters'])->toBe(65000);

    Livewire::test(ListExpenses::class)
        ->assertOk()
        ->assertSee('مصروفات نثرية')
        ->assertSee('سلف موظفين')
        ->assertSee('سارة ممرضة')
        ->assertSee('أدوات نظافة وضيافة')
        ->callTableAction('delete', $advanceExpense)
        ->assertHasNoTableActionErrors();

    $pettyExpense = Expense::query()->where('category', ExpenseCategory::PettyCash->value)->firstOrFail();
    Livewire::test(ListExpenses::class)
        ->callTableAction('delete', $pettyExpense)
        ->assertHasNoTableActionErrors();

    expect($advanceExpense->fresh()->trashed())->toBeTrue()
        ->and($pettyExpense->fresh()->trashed())->toBeTrue()
        ->and(EmployeeAdjustment::query()->whereKey($advanceExpense->employee_adjustment_id)->exists())->toBeFalse()
        ->and($payroll->fresh()->advances_piasters)->toBe(0)
        ->and($payroll->fresh()->net_salary_piasters)->toBe(300000);

    $reportAfterCancel = app(FinancialReportService::class)->summarize($today, $today);
    expect($reportAfterCancel['expenses']['total_expenses_piasters'])->toBe(0)
        ->and($reportAfterCancel['payroll']['advances_piasters'])->toBe(0)
        ->and($reportAfterCancel['net']['total_outflows_piasters'])->toBe(0);
});
