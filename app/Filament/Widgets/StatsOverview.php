<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentStatus;
use App\Enums\DentalLabTransactionKind;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Models\Appointment;
use App\Models\DentalLabTransaction;
use App\Models\Doctor;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\Payment;
use App\Support\Money;
use Carbon\Carbon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class StatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $cairoNow = Carbon::now('Africa/Cairo');
        $today = $cairoNow->toDateString();
        $user = auth()->user();
        $isOwner = $user?->hasRole('owner') ?? false;
        $scopeToUserOnly = $user !== null && ! $isOwner;

        $fromUtc = Carbon::parse($today, 'Africa/Cairo')->startOfDay()->utc();
        $toUtc = Carbon::parse($today, 'Africa/Cairo')->addDay()->startOfDay()->utc();

        $todayBookingsQuery = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('confirmed_by', $user->id));
        $todayBookings = $todayBookingsQuery->count();

        $pendingQuery = Appointment::query()
            ->where('status', AppointmentStatus::Pending->value);
        if ($user) {
            $user->scopeAccessibleAppointments($pendingQuery);
        }
        $pendingCount = $pendingQuery->count();

        $paymentsBase = fn () => Payment::query()
            ->where('paid_at', '>=', $fromUtc)
            ->where('paid_at', '<', $toUtc)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('received_by', $user->id));

        $cashNet = (int) $paymentsBase()
            ->where('method', PaymentMethod::Cash->value)
            ->selectRaw('COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net', [PaymentKind::Payment->value])
            ->value('net');

        $electronicNet = (int) $paymentsBase()
            ->whereIn('method', [PaymentMethod::Card->value, PaymentMethod::Wallet->value, PaymentMethod::Instapay->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net', [PaymentKind::Payment->value])
            ->value('net');

        $todayRemaining = (int) Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('confirmed_by', $user->id))
            ->selectRaw('COALESCE(SUM(total_piasters - paid_piasters), 0) as rem')
            ->value('rem');

        $allowedSpecialties = $user?->allowedSpecialtyIds();

        // Expenses (scoped to today and individual account for non-owners)
        $expenses = Expense::query()
            ->whereDate('expense_date', $today)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('recorded_by', $user->id))
            ->get(['category', 'amount_piasters']);

        $totalExpenses = (int) $expenses->sum('amount_piasters');
        $advanceExpenses = (int) $expenses
            ->filter(fn (Expense $ex): bool => $ex->category === ExpenseCategory::EmployeeAdvance)
            ->sum('amount_piasters');
        $nonAdvanceExpenses = $totalExpenses - $advanceExpenses;

        // External Lab & Partner Payments (scoped to today and individual account for non-owners)
        $labPayments = DentalLabTransaction::query()
            ->join('dental_labs', 'dental_labs.id', '=', 'dental_lab_transactions.dental_lab_id')
            ->where('dental_lab_transactions.kind', DentalLabTransactionKind::Payment->value)
            ->where('dental_lab_transactions.occurred_at', '>=', $fromUtc)
            ->where('dental_lab_transactions.occurred_at', '<', $toUtc)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('dental_lab_transactions.recorded_by', $user->id))
            ->get([
                'dental_labs.kind as partner_kind',
                'dental_lab_transactions.amount_piasters',
            ]);

        $externalLabPaid = (int) $labPayments
            ->filter(fn ($row): bool => (string) $row->partner_kind === PartnerKind::ExternalLab->value)
            ->sum('amount_piasters');
        $prostheticPaid = (int) $labPayments
            ->filter(fn ($row): bool => (string) $row->partner_kind === PartnerKind::Prosthetic->value)
            ->sum('amount_piasters');
        $totalLabPayments = $externalLabPaid + $prostheticPaid;

        $salariesPaidToday = (int) EmployeePayroll::query()
            ->where('status', PayrollStatus::Paid->value)
            ->where('paid_at', '>=', $fromUtc)
            ->where('paid_at', '<', $toUtc)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('paid_by', $user->id))
            ->sum('net_salary_piasters');

        $collectedTotal = $cashNet + $electronicNet;
        $totalSpent = $totalExpenses + $totalLabPayments + $salariesPaidToday;
        $netToday = $collectedTotal - $totalSpent;

        $availableDoctors = Doctor::query()
            ->where('is_available', true)
            ->when($allowedSpecialties !== null, fn (Builder $q) => $q->whereIn('specialty_id', empty($allowedSpecialties) ? [0] : $allowedSpecialties))
            ->count();

        $accountBadge = $scopeToUserOnly ? ' · حساب: ' . $user->name : '';

        $collectedDesc = 'نقدي: ' . Money::format($cashNet) . ' · إلكتروني: ' . Money::format($electronicNet) . $accountBadge;

        $expensesDesc = $advanceExpenses > 0
            ? 'نثرية ومستلزمات: ' . Money::format($nonAdvanceExpenses) . ' · سلف: ' . Money::format($advanceExpenses) . $accountBadge
            : ($scopeToUserOnly ? 'حساب: ' . $user->name : 'إجمالي مصروفات اليوم');

        $labDesc = $prostheticPaid > 0
            ? 'معامل خارجية: ' . Money::format($externalLabPaid) . ' · شركات تركيبات: ' . Money::format($prostheticPaid) . $accountBadge
            : ($scopeToUserOnly ? 'حساب: ' . $user->name : 'إجمالي مدفوعات المعامل اليوم');

        $netDesc = 'المحصل: ' . Money::format($collectedTotal) . ' − المنصرف: ' . Money::format($totalSpent)
            . ($salariesPaidToday > 0 ? ' (منها مرتبات: ' . Money::format($salariesPaidToday) . ')' : '')
            . $accountBadge;

        return [
            Stat::make('حجوزات اليوم', $todayBookings)
                ->description($scopeToUserOnly ? 'حساب: ' . $user->name : null)
                ->color('primary'),
            Stat::make('بانتظار التأكيد', $pendingCount)
                ->color($pendingCount > 0 ? 'warning' : 'success'),
            Stat::make('المحصّل اليوم', Money::format($collectedTotal))
                ->description($collectedDesc)
                ->color('success'),
            Stat::make('توتال المصروفات', Money::format($totalExpenses))
                ->description($expensesDesc)
                ->color($totalExpenses > 0 ? 'danger' : 'gray'),
            Stat::make('مدفوعات المعامل الخارجية', Money::format($totalLabPayments))
                ->description($labDesc)
                ->color($totalLabPayments > 0 ? 'warning' : 'gray'),
            Stat::make('صافي اليوم', Money::format($netToday))
                ->description($netDesc)
                ->color($netToday >= 0 ? 'success' : 'danger'),
            Stat::make('المتبقي لحجوزات اليوم', Money::format($todayRemaining))
                ->color($todayRemaining > 0 ? 'danger' : 'success'),
            Stat::make('دكاترة متاحين', $availableDoctors)
                ->color('info'),
        ];
    }
}
