<?php

use App\Enums\AdjustmentKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Filament\Resources\EmployeePayrolls\Pages\ListEmployeePayrolls;
use App\Models\Employee;
use App\Models\EmployeePayroll;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function makeEmployee(int $salaryPiasters = 500000, bool $active = true): Employee
{
    return Employee::query()->create([
        'name' => 'أحمد علي ' . uniqid(),
        'phone' => '01012345678',
        'job_title' => 'استقبال',
        'base_salary_piasters' => $salaryPiasters,
        'is_active' => $active,
    ]);
}

test('generateForMonth creates draft payrolls only for active employees with salary snapshot', function (): void {
    $active = makeEmployee(600000, true);
    $inactive = makeEmployee(400000, false);

    $service = app(PayrollService::class);
    $created = $service->generateForMonth('2026-12');

    expect($created)->toBe(1);
    expect(EmployeePayroll::query()->where('employee_id', $active->id)->where('month', '2026-12')->first())
        ->not->toBeNull()
        ->base_salary_piasters->toBe(600000)
        ->net_salary_piasters->toBe(600000)
        ->status->toBe(PayrollStatus::Draft);

    expect(EmployeePayroll::query()->where('employee_id', $inactive->id)->exists())->toBeFalse();
});

test('advances and penalties update cached totals and net salary accurately', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $emp = makeEmployee(500000); // 5,000 EGP
    $service = app(PayrollService::class);

    // 1,500 EGP advance
    $service->recordAdjustment($emp, '2026-12', AdjustmentKind::Advance, 150000, 'سلفة طارئة', '2026-12-05', $owner);
    // 250 EGP penalty
    $service->recordAdjustment($emp, '2026-12', AdjustmentKind::Penalty, 25000, 'تأخير', '2026-12-10', $owner);

    $payroll = EmployeePayroll::query()->where('employee_id', $emp->id)->where('month', '2026-12')->firstOrFail();

    expect($payroll->advances_piasters)->toBe(150000)
        ->and($payroll->penalties_piasters)->toBe(25000)
        ->and($payroll->net_salary_piasters)->toBe(325000);
});

test('advance exceeding remaining net salary is rejected', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $emp = makeEmployee(300000); // 3,000 EGP
    $service = app(PayrollService::class);

    $service->recordAdjustment($emp, '2026-12', AdjustmentKind::Advance, 200000, 'سلفة أولى', '2026-12-02', $owner);

    expect(fn () => $service->recordAdjustment($emp, '2026-12', AdjustmentKind::Advance, 150000, 'سلفة زائدة', '2026-12-10', $owner))
        ->toThrow(ValidationException::class);
});

test('settling payroll marks month paid and blocks further adjustments', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $emp = makeEmployee(400000);
    $service = app(PayrollService::class);

    $payroll = $service->getOrCreateMonthlyPayroll($emp, '2026-12');
    $service->recordAdjustment($emp, '2026-12', AdjustmentKind::Advance, 100000, 'سلفة', '2026-12-03', $owner);
    $payroll->refresh();

    // Non-cash without reference rejected
    expect(fn () => $service->settlePayroll($payroll, PaymentMethod::Instapay, null, null, $owner))
        ->toThrow(ValidationException::class);

    $settled = $service->settlePayroll($payroll, PaymentMethod::Instapay, 'TXN-55', 'صرف ديسمبر', $owner);

    expect($settled->status)->toBe(PayrollStatus::Paid)
        ->and($settled->paid_at)->not->toBeNull()
        ->and($settled->net_salary_piasters)->toBe(300000);

    expect(fn () => $service->recordAdjustment($emp, '2026-12', AdjustmentKind::Penalty, 5000, 'بعد الصرف', '2026-12-28', $owner))
        ->toThrow(ValidationException::class);
});

test('filament payroll actions work for owner and are blocked for reception', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
    $reception->assignRole('reception');

    $emp = makeEmployee(500000);
    $month = now('Africa/Cairo')->format('Y-m');
    $payroll = app(PayrollService::class)->getOrCreateMonthlyPayroll($emp, $month);

    expect($reception->can('viewAny', Employee::class))->toBeFalse()
        ->and($reception->can('viewAny', EmployeePayroll::class))->toBeFalse();

    $this->actingAs($owner);

    Livewire::test(ListEmployeePayrolls::class)
        ->callTableAction('add_advance', $payroll, data: [
            'amount_egp' => 1000,
            'reason' => 'سلفة',
            'occurred_on' => now('Africa/Cairo')->toDateString(),
        ])
        ->assertHasNoTableActionErrors()
        ->callTableAction('add_penalty', $payroll, data: [
            'amount_egp' => 200,
            'reason' => 'غياب',
            'occurred_on' => now('Africa/Cairo')->toDateString(),
        ])
        ->assertHasNoTableActionErrors()
        ->callTableAction('settle', $payroll, data: [
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->assertHasNoTableActionErrors();

    $payroll->refresh();
    expect($payroll->advances_piasters)->toBe(100000)
        ->and($payroll->penalties_piasters)->toBe(20000)
        ->and($payroll->net_salary_piasters)->toBe(380000)
        ->and($payroll->status)->toBe(PayrollStatus::Paid);
});
