<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Enums\AdjustmentKind;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\SupplyCompany;
use App\Services\PayrollService;
use App\Services\SupplyCompanyService;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateExpense extends CreateRecord
{
    protected static string $resource = ExpenseResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['recorded_by'] = auth()->id();

        return $data;
    }

    protected function handleRecordCreation(array $data): Model
    {
        $category = $data['category'] instanceof ExpenseCategory
            ? $data['category']
            : ExpenseCategory::from((string) $data['category']);

        if ($category === ExpenseCategory::EmployeeAdvance) {
            $employee = Employee::query()->findOrFail($data['employee_id']);
            $occurredOn = Carbon::parse($data['expense_date'], 'Africa/Cairo');
            $month = $occurredOn->format('Y-m');
            $reason = filled($data['title'] ?? null)
                ? trim((string) $data['title'])
                : "سلفة — {$employee->name}";

            try {
                $adjustment = app(PayrollService::class)->recordAdjustment(
                    employee: $employee,
                    month: $month,
                    kind: AdjustmentKind::Advance,
                    amountPiasters: (int) $data['amount_piasters'],
                    reason: $reason,
                    occurredOn: $occurredOn,
                    by: auth()->user(),
                    notes: $data['notes'] ?? null,
                    fromExpense: true,
                );
            } catch (ValidationException $e) {
                Notification::make()
                    ->title(collect($e->errors())->flatten()->first() ?? 'تعذر تسجيل السلفة')
                    ->danger()
                    ->send();
                $this->halt(shouldRollbackDatabaseTransaction: true);

                throw $e;
            }

            $data['title'] = $reason;
            $data['employee_id'] = $employee->id;
            $data['employee_adjustment_id'] = $adjustment->id;
            $data['supply_company_id'] = null;
            $data['supply_company_transaction_id'] = null;

            return Expense::query()->create($data);
        }

        if ($category === ExpenseCategory::Supplies && filled($data['supply_company_id'] ?? null)) {
            $company = SupplyCompany::query()->findOrFail($data['supply_company_id']);
            $method = $data['payment_method'] instanceof PaymentMethod
                ? $data['payment_method']
                : PaymentMethod::from((string) ($data['payment_method'] ?? PaymentMethod::Cash->value));
            $nowCairo = Carbon::now('Africa/Cairo');
            $expenseDate = Carbon::parse($data['expense_date'], 'Africa/Cairo')->toDateString();
            $occurredAt = $expenseDate === $nowCairo->toDateString()
                ? $nowCairo
                : Carbon::parse($expenseDate, 'Africa/Cairo')->setTime(12, 0);

            $description = filled($data['title'] ?? null)
                ? trim((string) $data['title'])
                : "سداد — {$company->name}";

            $data['title'] = $description;
            $data['employee_id'] = null;
            $data['employee_adjustment_id'] = null;
            $data['supply_company_id'] = $company->id;
            $data['supply_company_transaction_id'] = null;

            $expense = Expense::query()->create($data);

            try {
                app(SupplyCompanyService::class)->recordPayment(
                    company: $company,
                    amountPiasters: (int) $data['amount_piasters'],
                    method: $method,
                    reference: $data['reference'] ?? null,
                    description: $description,
                    by: auth()->user(),
                    occurredAt: $occurredAt,
                    existingExpense: $expense,
                    notes: $data['notes'] ?? null,
                );
            } catch (ValidationException $e) {
                Notification::make()
                    ->title(collect($e->errors())->flatten()->first() ?? 'تعذر تسجيل الدفعة')
                    ->danger()
                    ->send();
                $this->halt(shouldRollbackDatabaseTransaction: true);

                throw $e;
            }

            return $expense->fresh();
        }

        $data['employee_id'] = null;
        $data['employee_adjustment_id'] = null;
        $data['supply_company_id'] = null;
        $data['supply_company_transaction_id'] = null;

        return Expense::query()->create($data);
    }
}
