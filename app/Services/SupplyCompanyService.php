<?php

namespace App\Services;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\SupplyCompanyTransactionKind;
use App\Models\Expense;
use App\Models\SupplyCompany;
use App\Models\SupplyCompanyTransaction;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplyCompanyService
{
    public function recordCharge(
        SupplyCompany $company,
        int $amountPiasters,
        ?string $description,
        User $by,
        ?string $reference = null,
        ?CarbonInterface $occurredAt = null,
    ): SupplyCompanyTransaction {
        if (! $by->can('supply_companies.manage') && ! $by->hasRole('owner')) {
            throw new AuthorizationException('ليس لديك صلاحية إضافة فواتير لشركات المستلزمات.');
        }

        if ($amountPiasters <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'يجب أن يكون المبلغ أكبر من صفر.',
            ]);
        }

        $cleanRef = $reference !== null && trim($reference) !== '' ? trim($reference) : null;
        $cleanDesc = filled($description) ? trim((string) $description) : 'فاتورة توريد مستلزمات';

        return DB::transaction(function () use ($company, $amountPiasters, $cleanDesc, $cleanRef, $by, $occurredAt): SupplyCompanyTransaction {
            /** @var SupplyCompany $locked */
            $locked = SupplyCompany::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            $tx = SupplyCompanyTransaction::query()->create([
                'supply_company_id' => $locked->id,
                'expense_id' => null,
                'kind' => SupplyCompanyTransactionKind::Charge,
                'amount_piasters' => $amountPiasters,
                'description' => $cleanDesc,
                'payment_method' => null,
                'reference' => $cleanRef,
                'recorded_by' => $by->id,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            $this->recalculateTotals($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'transaction_id' => $tx->id,
                    'amount_piasters' => $amountPiasters,
                    'description' => $cleanDesc,
                    'reference' => $cleanRef,
                    'balance_piasters' => $locked->balance_piasters,
                ])
                ->log('added_supply_company_charge');

            return $tx;
        });
    }

    public function recordPayment(
        SupplyCompany $company,
        int $amountPiasters,
        PaymentMethod $method,
        ?string $reference,
        ?string $description,
        User $by,
        ?CarbonInterface $occurredAt = null,
        ?Expense $existingExpense = null,
        ?string $notes = null,
    ): SupplyCompanyTransaction {
        $canPay = $by->can('supply_companies.pay')
            || $by->can('supply_companies.manage')
            || $by->can('expenses.manage')
            || $by->roles()->exists();

        if (! $canPay) {
            throw new AuthorizationException('ليس لديك صلاحية تسجيل دفعات لشركات المستلزمات.');
        }

        if ($amountPiasters <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'يجب أن يكون المبلغ أكبر من صفر.',
            ]);
        }

        $cleanRef = $reference !== null ? trim($reference) : null;
        if ($method->requiresReference() && blank($cleanRef)) {
            throw ValidationException::withMessages([
                'reference' => 'اكتب رقم العملية.',
            ]);
        }

        return DB::transaction(function () use (
            $company,
            $amountPiasters,
            $method,
            $cleanRef,
            $description,
            $by,
            $occurredAt,
            $existingExpense,
            $notes,
        ): SupplyCompanyTransaction {
            /** @var SupplyCompany $locked */
            $locked = SupplyCompany::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();

            $effectiveOccurredAt = $occurredAt ?? now();
            $cleanDesc = filled($description) ? trim((string) $description) : "سداد — {$locked->name}";

            $tx = SupplyCompanyTransaction::query()->create([
                'supply_company_id' => $locked->id,
                'expense_id' => $existingExpense?->id,
                'kind' => SupplyCompanyTransactionKind::Payment,
                'amount_piasters' => $amountPiasters,
                'description' => $cleanDesc,
                'payment_method' => $method,
                'reference' => $cleanRef ?: null,
                'recorded_by' => $by->id,
                'occurred_at' => $effectiveOccurredAt,
            ]);

            if ($existingExpense !== null) {
                $existingExpense->forceFill([
                    'supply_company_id' => $locked->id,
                    'supply_company_transaction_id' => $tx->id,
                ])->save();
            } else {
                $expenseDate = Carbon::instance($effectiveOccurredAt)
                    ->setTimezone('Africa/Cairo')
                    ->toDateString();

                $expense = Expense::query()->create([
                    'supply_company_id' => $locked->id,
                    'supply_company_transaction_id' => $tx->id,
                    'category' => ExpenseCategory::Supplies,
                    'title' => $cleanDesc,
                    'amount_piasters' => $amountPiasters,
                    'payment_method' => $method,
                    'reference' => $cleanRef ?: null,
                    'expense_date' => $expenseDate,
                    'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                    'recorded_by' => $by->id,
                ]);

                $tx->forceFill(['expense_id' => $expense->id])->save();
            }

            $this->recalculateTotals($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'transaction_id' => $tx->id,
                    'expense_id' => $tx->expense_id,
                    'amount_piasters' => $amountPiasters,
                    'method' => $method->value,
                    'reference' => $cleanRef,
                    'balance_piasters' => $locked->balance_piasters,
                ])
                ->log('paid_supply_company');

            return $tx;
        });
    }

    public function cancelTransaction(SupplyCompanyTransaction $transaction, User $by, bool $fromExpense = false): void
    {
        $canManage = $by->can('supply_companies.manage') || $by->hasRole('owner');
        $canCancelPayment = $canManage
            || ($transaction->kind === SupplyCompanyTransactionKind::Payment
                && ($by->can('supply_companies.pay')
                    || ($fromExpense && ($by->can('expenses.manage') || $by->roles()->exists()))));

        if (! $canCancelPayment) {
            throw new AuthorizationException('ليس لديك صلاحية إلغاء هذه الحركة.');
        }

        if ($transaction->kind === SupplyCompanyTransactionKind::Reversal) {
            throw ValidationException::withMessages([
                'kind' => 'لا يمكن إلغاء حركة تسوية.',
            ]);
        }

        DB::transaction(function () use ($transaction, $by): void {
            /** @var SupplyCompany $locked */
            $locked = SupplyCompany::query()
                ->whereKey($transaction->supply_company_id)
                ->lockForUpdate()
                ->firstOrFail();

            $txId = $transaction->id;
            $kind = $transaction->kind->value;
            $amount = $transaction->amount_piasters;
            $description = $transaction->description;

            $linkedExpense = $transaction->expense_id
                ? Expense::query()->find($transaction->expense_id)
                : Expense::query()->where('supply_company_transaction_id', $txId)->first();

            if ($linkedExpense) {
                $linkedExpense->forceFill(['supply_company_transaction_id' => null])->save();
                $linkedExpense->delete();
            }

            $transaction->delete();
            $this->recalculateTotals($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'transaction_id' => $txId,
                    'kind' => $kind,
                    'amount_piasters' => $amount,
                    'description' => $description,
                    'balance_piasters' => $locked->balance_piasters,
                ])
                ->log("cancelled_supply_company_{$kind}");
        });
    }

    public function cancelExpensePayment(Expense $expense, User $by): void
    {
        if (! $by->can('expenses.manage') && ! $by->roles()->exists()) {
            throw new AuthorizationException('ليس لديك صلاحية إلغاء المصروفات.');
        }

        if ($expense->supply_company_transaction_id !== null) {
            $tx = SupplyCompanyTransaction::query()->find($expense->supply_company_transaction_id);
            if ($tx) {
                $this->cancelTransaction($tx, $by, fromExpense: true);

                return;
            }
        }

        $expense->delete();
    }

    public function recalculateTotals(SupplyCompany $company): void
    {
        $charges = (int) $company->transactions()
            ->where('kind', SupplyCompanyTransactionKind::Charge->value)
            ->sum('amount_piasters');

        $reversals = (int) $company->transactions()
            ->where('kind', SupplyCompanyTransactionKind::Reversal->value)
            ->sum('amount_piasters');

        $payments = (int) $company->transactions()
            ->where('kind', SupplyCompanyTransactionKind::Payment->value)
            ->sum('amount_piasters');

        $totalBilled = max(0, $charges - $reversals);
        $balance = $totalBilled - $payments;

        $company->forceFill([
            'total_billed_piasters' => $totalBilled,
            'total_paid_piasters' => $payments,
            'balance_piasters' => $balance,
        ])->save();
    }
}
