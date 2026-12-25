<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentStatus;
use App\Enums\DentalLabTransactionKind;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Enums\WorkShift;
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
        $shift = $user?->effectiveDashboardShift();

        [$fromUtc, $toUtc] = $shift !== null
            ? $shift->cairoRangeForDate($today)
            : [
                Carbon::parse($today, 'Africa/Cairo')->startOfDay()->utc(),
                Carbon::parse($today, 'Africa/Cairo')->addDay()->startOfDay()->utc(),
            ];

        $shiftScopeAppointments = function (Builder $query) use ($shift, $fromUtc, $toUtc): void {
            if ($shift === null) {
                return;
            }

            $query->where(function (Builder $sq) use ($shift, $fromUtc, $toUtc): void {
                $sq->whereBetween('slot_time', $shift->slotTimeBounds())
                    ->orWhere(function (Builder $nq) use ($fromUtc, $toUtc): void {
                        $nq->whereNull('slot_time')
                            ->where('created_at', '>=', $fromUtc)
                            ->where('created_at', '<', $toUtc);
                    });
            });
        };

        $todayBookingsQuery = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value);
        if ($user) {
            $user->scopeAccessibleAppointments($todayBookingsQuery);
        }
        $shiftScopeAppointments($todayBookingsQuery);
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
            ->when(
                $user && $user->hasWorkstationRestrictions(),
                fn (Builder $q) => $q->whereHas('appointment', fn (Builder $aq) => $user->scopeAccessibleAppointments($aq)),
            );

        $cashNet = (int) $paymentsBase()
            ->where('method', PaymentMethod::Cash->value)
            ->selectRaw('COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net', [PaymentKind::Payment->value])
            ->value('net');

        $electronicNet = (int) $paymentsBase()
            ->whereIn('method', [PaymentMethod::Card->value, PaymentMethod::Wallet->value, PaymentMethod::Instapay->value])
            ->selectRaw('COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net', [PaymentKind::Payment->value])
            ->value('net');

        $todayRemainingQuery = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value);
        if ($user) {
            $user->scopeAccessibleAppointments($todayRemainingQuery);
        }
        $shiftScopeAppointments($todayRemainingQuery);
        $todayRemaining = (int) $todayRemainingQuery
            ->selectRaw('COALESCE(SUM(total_piasters - paid_piasters), 0) as rem')
            ->value('rem');

        // Expenses (scoped to today, workstation, and user's shift)
        $wsPeerUserIds = $user?->workstationPeerUserIds();
        $allowedSpecialties = $user?->allowedSpecialtyIds();

        $expenses = Expense::query()
            ->whereDate('expense_date', $today)
            ->when($wsPeerUserIds !== null && $user !== null, function (Builder $q) use ($user, $wsPeerUserIds): void {
                $q->where(function (Builder $sub) use ($user, $wsPeerUserIds): void {
                    $sub->whereHas('appointment', fn (Builder $aq) => $user->scopeAccessibleAppointments($aq))
                        ->orWhere(function (Builder $manual) use ($wsPeerUserIds): void {
                            $manual->whereNull('appointment_id')->whereIn('recorded_by', $wsPeerUserIds);
                        });
                });
            })
            ->get(['category', 'amount_piasters', 'expense_date', 'created_at']);

        if ($shift !== null) {
            $expenses = $expenses->filter(
                fn (Expense $ex): bool => WorkShift::fromDateAndCreatedAt($ex->expense_date, $ex->created_at) === $shift,
            );
        }

        $totalExpenses = (int) $expenses->sum('amount_piasters');
        $advanceExpenses = (int) $expenses
            ->filter(fn (Expense $ex): bool => $ex->category === ExpenseCategory::EmployeeAdvance)
            ->sum('amount_piasters');
        $nonAdvanceExpenses = $totalExpenses - $advanceExpenses;

        // External Lab & Partner Payments (scoped to today, workstation, and user's shift)
        $labPayments = DentalLabTransaction::query()
            ->join('dental_labs', 'dental_labs.id', '=', 'dental_lab_transactions.dental_lab_id')
            ->where('dental_lab_transactions.kind', DentalLabTransactionKind::Payment->value)
            ->where('dental_lab_transactions.occurred_at', '>=', $fromUtc)
            ->where('dental_lab_transactions.occurred_at', '<', $toUtc)
            ->when($user && $user->hasWorkstationRestrictions(), function (Builder $q) use ($user, $allowedSpecialties, $wsPeerUserIds): void {
                $q->where(function (Builder $sub) use ($user, $allowedSpecialties, $wsPeerUserIds): void {
                    $sub->whereHas('appointment', fn (Builder $aq) => $user->scopeAccessibleAppointments($aq));
                    if (! empty($allowedSpecialties)) {
                        $sub->orWhere(function (Builder $docSub) use ($allowedSpecialties): void {
                            $docSub->whereNull('dental_lab_transactions.appointment_id')
                                ->whereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $allowedSpecialties));
                        });
                    }
                    if (! empty($wsPeerUserIds)) {
                        $sub->orWhere(function (Builder $userSub) use ($wsPeerUserIds): void {
                            $userSub->whereNull('dental_lab_transactions.appointment_id')
                                ->whereNull('dental_lab_transactions.doctor_id')
                                ->whereIn('dental_lab_transactions.recorded_by', $wsPeerUserIds);
                        });
                    }
                });
            })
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
            ->when($wsPeerUserIds !== null, function (Builder $q) use ($wsPeerUserIds): void {
                $q->where(function (Builder $sub) use ($wsPeerUserIds): void {
                    $sub->whereIn('paid_by', $wsPeerUserIds)
                        ->orWhereHas('employee', fn (Builder $eq) => $eq->whereIn('user_id', $wsPeerUserIds));
                });
            })
            ->sum('net_salary_piasters');

        $collectedTotal = $cashNet + $electronicNet;
        $totalSpent = $totalExpenses + $totalLabPayments + $salariesPaidToday;
        $netToday = $collectedTotal - $totalSpent;

        $availableDoctors = Doctor::query()
            ->where('is_available', true)
            ->when($allowedSpecialties !== null, fn (Builder $q) => $q->whereIn('specialty_id', empty($allowedSpecialties) ? [0] : $allowedSpecialties))
            ->count();

        $shiftBadge = $shift !== null ? ' · ' . $shift->shortLabel() : '';

        $collectedDesc = 'نقدي: ' . Money::format($cashNet) . ' · إلكتروني: ' . Money::format($electronicNet) . $shiftBadge;

        $expensesDesc = $advanceExpenses > 0
            ? 'نثرية ومستلزمات: ' . Money::format($nonAdvanceExpenses) . ' · سلف: ' . Money::format($advanceExpenses) . $shiftBadge
            : ($shift !== null ? $shift->getLabel() : 'إجمالي مصروفات اليوم');

        $labDesc = $prostheticPaid > 0
            ? 'معامل خارجية: ' . Money::format($externalLabPaid) . ' · شركات تركيبات: ' . Money::format($prostheticPaid) . $shiftBadge
            : ($shift !== null ? $shift->getLabel() : 'إجمالي مدفوعات المعامل اليوم');

        $netDesc = 'المحصل: ' . Money::format($collectedTotal) . ' − المنصرف: ' . Money::format($totalSpent)
            . ($salariesPaidToday > 0 ? ' (منها مرتبات: ' . Money::format($salariesPaidToday) . ')' : '')
            . $shiftBadge;

        return [
            Stat::make('حجوزات اليوم', $todayBookings)
                ->description($shift !== null ? $shift->shortLabel() : null)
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
