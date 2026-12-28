<?php

namespace App\Services;

use App\Enums\AdjustmentKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Models\Employee;
use App\Models\EmployeeAdjustment;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function getOrCreateMonthlyPayroll(Employee $employee, string $month): EmployeePayroll
    {
        $this->assertValidMonth($month);

        return EmployeePayroll::query()->firstOrCreate(
            [
                'employee_id' => $employee->id,
                'month' => $month,
            ],
            [
                'base_salary_piasters' => $employee->base_salary_piasters,
                'advances_piasters' => 0,
                'penalties_piasters' => 0,
                'bonuses_piasters' => 0,
                'net_salary_piasters' => $employee->base_salary_piasters,
                'status' => PayrollStatus::Draft,
            ],
        );
    }

    public function generateForMonth(string $month): int
    {
        $this->assertValidMonth($month);

        $employees = Employee::query()->where('is_active', true)->get();
        $created = 0;

        foreach ($employees as $employee) {
            $exists = EmployeePayroll::query()
                ->where('employee_id', $employee->id)
                ->where('month', $month)
                ->exists();

            if (! $exists) {
                $this->getOrCreateMonthlyPayroll($employee, $month);
                $created++;
            }
        }

        return $created;
    }

    public function recordAdjustment(
        Employee $employee,
        string $month,
        AdjustmentKind $kind,
        int $amountPiasters,
        string $reason,
        Carbon|string $occurredOn,
        User $by,
        ?string $notes = null,
        bool $fromExpense = false,
    ): EmployeeAdjustment {
        $canManageFromExpense = $fromExpense && $kind === AdjustmentKind::Advance && ($by->can('expenses.manage') || $by->roles()->exists());
        if (! $by->can('payroll.manage') && ! $canManageFromExpense) {
            throw new AuthorizationException('ليس لديك صلاحية تسجيل السلف أو الجزاءات.');
        }

        $this->assertValidMonth($month);

        if ($amountPiasters <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'يجب أن يكون المبلغ أكبر من صفر.',
            ]);
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'اكتب السبب.',
            ]);
        }

        $payroll = $this->getOrCreateMonthlyPayroll($employee, $month);
        $dateString = ($occurredOn instanceof Carbon ? $occurredOn : Carbon::parse($occurredOn, 'Africa/Cairo'))->toDateString();

        return DB::transaction(function () use (
            $payroll,
            $employee,
            $month,
            $kind,
            $amountPiasters,
            $cleanReason,
            $dateString,
            $by,
            $notes,
        ): EmployeeAdjustment {
            /** @var EmployeePayroll $locked */
            $locked = EmployeePayroll::query()->whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PayrollStatus::Paid) {
                throw ValidationException::withMessages([
                    'month' => 'تم صرف راتب هذا الشهر بالفعل ولا يمكن التعديل.',
                ]);
            }

            $this->recalculateFromLedger($locked);

            if ($kind === AdjustmentKind::Advance && $amountPiasters > $locked->net_salary_piasters) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ السلفة أكبر من المتبقي من راتب هذا الشهر.',
                ]);
            }

            $adjustment = EmployeeAdjustment::query()->create([
                'employee_payroll_id' => $locked->id,
                'employee_id' => $employee->id,
                'month' => $month,
                'kind' => $kind,
                'amount_piasters' => $amountPiasters,
                'reason' => $cleanReason,
                'occurred_on' => $dateString,
                'recorded_by' => $by->id,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $this->recalculateFromLedger($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'adjustment_id' => $adjustment->id,
                    'kind' => $kind->value,
                    'amount_piasters' => $amountPiasters,
                    'reason' => $cleanReason,
                    'net_salary_piasters' => $locked->net_salary_piasters,
                ])
                ->log("recorded_employee_{$kind->value}");

            return $adjustment;
        });
    }

    public function settlePayroll(
        EmployeePayroll $payroll,
        PaymentMethod $method,
        ?string $reference,
        ?string $note,
        User $by,
    ): EmployeePayroll {
        if (! $by->can('payroll.settle')) {
            throw new AuthorizationException('ليس لديك صلاحية صرف الرواتب.');
        }

        $cleanRef = $reference !== null ? trim($reference) : null;
        if ($method->requiresReference() && blank($cleanRef)) {
            throw ValidationException::withMessages([
                'reference' => 'اكتب رقم العملية.',
            ]);
        }

        return DB::transaction(function () use ($payroll, $method, $cleanRef, $note, $by): EmployeePayroll {
            /** @var EmployeePayroll $locked */
            $locked = EmployeePayroll::query()->whereKey($payroll->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === PayrollStatus::Paid) {
                throw ValidationException::withMessages([
                    'status' => 'تم صرف راتب هذا الشهر بالفعل.',
                ]);
            }

            $this->recalculateFromLedger($locked);

            if ($locked->net_salary_piasters < 0) {
                throw ValidationException::withMessages([
                    'net_salary_piasters' => 'لا يمكن صرف راتب صافي قيمته أقل من صفر.',
                ]);
            }

            $locked->forceFill([
                'status' => PayrollStatus::Paid,
                'paid_at' => now(),
                'paid_by' => $by->id,
                'payment_method' => $method,
                'payment_reference' => $cleanRef ?: null,
                'notes' => $note !== null && trim($note) !== '' ? trim($note) : $locked->notes,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'month' => $locked->month,
                    'net_salary_piasters' => $locked->net_salary_piasters,
                    'method' => $method->value,
                    'reference' => $cleanRef,
                ])
                ->log('settled_employee_payroll');

            return $locked->fresh(['employee', 'adjustments']);
        });
    }

    public function cancelAdjustment(EmployeeAdjustment $adjustment, User $by, bool $fromExpense = false): void
    {
        $canManageFromExpense = $fromExpense
            && $adjustment->kind === AdjustmentKind::Advance
            && ($by->can('expenses.manage') || $by->roles()->exists());

        if (! $by->can('payroll.manage') && ! $canManageFromExpense) {
            throw new AuthorizationException('ليس لديك صلاحية إلغاء السلف أو التسويات.');
        }

        DB::transaction(function () use ($adjustment, $by): void {
            /** @var EmployeePayroll $lockedPayroll */
            $lockedPayroll = EmployeePayroll::query()
                ->whereKey($adjustment->employee_payroll_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayroll->status === PayrollStatus::Paid) {
                throw ValidationException::withMessages([
                    'status' => 'تم صرف راتب هذا الشهر بالفعل ولا يمكن إلغاء هذا البند.',
                ]);
            }

            $amountPiasters = $adjustment->amount_piasters;
            $kindValue = $adjustment->kind->value;
            $adjustmentId = $adjustment->id;

            Expense::query()->where('employee_adjustment_id', $adjustment->id)->delete();
            $adjustment->delete();

            $this->recalculateFromLedger($lockedPayroll);

            activity()
                ->performedOn($lockedPayroll)
                ->causedBy($by)
                ->withProperties([
                    'adjustment_id' => $adjustmentId,
                    'kind' => $kindValue,
                    'amount_piasters' => $amountPiasters,
                    'net_salary_piasters' => $lockedPayroll->net_salary_piasters,
                ])
                ->log("cancelled_employee_{$kindValue}");
        });
    }

    public function cancelExpenseAdvance(Expense $expense, User $by): void
    {
        if (! $by->can('expenses.manage') && ! $by->roles()->exists()) {
            throw new AuthorizationException('ليس لديك صلاحية إلغاء المصروفات أو السلف.');
        }

        if ($expense->employee_adjustment_id !== null) {
            $adjustment = EmployeeAdjustment::query()->find($expense->employee_adjustment_id);
            if ($adjustment) {
                $this->cancelAdjustment($adjustment, $by, fromExpense: true);

                return;
            }
        }

        $expense->delete();
    }

    protected function recalculateFromLedger(EmployeePayroll $locked): void
    {
        $advances = (int) $locked->adjustments()
            ->where('kind', AdjustmentKind::Advance->value)
            ->sum('amount_piasters');

        $penalties = (int) $locked->adjustments()
            ->where('kind', AdjustmentKind::Penalty->value)
            ->sum('amount_piasters');

        $bonuses = (int) $locked->adjustments()
            ->where('kind', AdjustmentKind::Bonus->value)
            ->sum('amount_piasters');

        $net = $locked->base_salary_piasters + $bonuses - $advances - $penalties;

        $locked->forceFill([
            'advances_piasters' => $advances,
            'penalties_piasters' => $penalties,
            'bonuses_piasters' => $bonuses,
            'net_salary_piasters' => $net,
        ])->save();
    }

    protected function assertValidMonth(string $month): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw ValidationException::withMessages([
                'month' => 'صيغة الشهر غير صحيحة (المطلوب YYYY-MM).',
            ]);
        }
    }
}
