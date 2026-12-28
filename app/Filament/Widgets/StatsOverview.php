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
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

class StatsOverview extends Widget
{
    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.stats-overview';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $cairoNow = Carbon::now('Africa/Cairo');
        $today = $cairoNow->toDateString();
        $user = auth()->user();
        $isOwner = $user?->hasRole('owner') ?? false;
        $scopeToUserOnly = $user !== null && ! $isOwner;

        $fromUtc = Carbon::parse($today, 'Africa/Cairo')->startOfDay()->utc();
        $toUtc = Carbon::parse($today, 'Africa/Cairo')->addDay()->startOfDay()->utc();

        $todayBookings = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when($scopeToUserOnly, fn (Builder $q) => $q->where('confirmed_by', $user->id))
            ->count();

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
            ->whereNotIn('status', [AppointmentStatus::Cancelled->value, AppointmentStatus::Pending->value])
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
            'cards' => [
                [
                    'title' => 'حجوزات اليوم',
                    'value' => (string) $todayBookings,
                    'subtitle' => $scopeToUserOnly ? 'حساب: ' . $user->name : 'إجمالي حجوزات اليوم الفعالة',
                    'gradient' => 'linear-gradient(135deg, #0F766E 0%, #0D9488 100%)',
                    'ltr' => false,
                ],
                [
                    'title' => 'بانتظار التأكيد',
                    'value' => (string) $pendingCount,
                    'subtitle' => $pendingCount > 0 ? 'حجوزات تحتاج مراجعة وتأكيد' : 'لا توجد حجوزات معلقة',
                    'gradient' => $pendingCount > 0
                        ? 'linear-gradient(135deg, #D97706 0%, #B45309 100%)'
                        : 'linear-gradient(135deg, #10B981 0%, #059669 100%)',
                    'ltr' => false,
                ],
                [
                    'title' => 'المحصّل اليوم',
                    'value' => Money::format($collectedTotal),
                    'subtitle' => $collectedDesc,
                    'gradient' => 'linear-gradient(135deg, #2563EB 0%, #1D4ED8 100%)',
                    'ltr' => true,
                ],
                [
                    'title' => 'توتال المصروفات',
                    'value' => Money::format($totalExpenses),
                    'subtitle' => $expensesDesc,
                    'gradient' => $totalExpenses > 0
                        ? 'linear-gradient(135deg, #F43F5E 0%, #E11D48 100%)'
                        : 'linear-gradient(135deg, #64748B 0%, #475569 100%)',
                    'ltr' => true,
                ],
                [
                    'title' => 'مدفوعات المعامل الخارجية',
                    'value' => Money::format($totalLabPayments),
                    'subtitle' => $labDesc,
                    'gradient' => $totalLabPayments > 0
                        ? 'linear-gradient(135deg, #0EA5E9 0%, #0284C7 100%)'
                        : 'linear-gradient(135deg, #64748B 0%, #475569 100%)',
                    'ltr' => true,
                ],
                [
                    'title' => 'صافي اليوم',
                    'value' => Money::format($netToday),
                    'subtitle' => $netDesc,
                    'gradient' => $netToday >= 0
                        ? 'linear-gradient(135deg, #10B981 0%, #047857 100%)'
                        : 'linear-gradient(135deg, #DC2626 0%, #991B1B 100%)',
                    'ltr' => true,
                ],
                [
                    'title' => 'المتبقي لحجوزات اليوم',
                    'value' => Money::format($todayRemaining),
                    'subtitle' => $todayRemaining > 0 ? 'مبالغ متبقية قيد التحصيل' : 'جميع الفواتير محصّلة بالكامل',
                    'gradient' => $todayRemaining > 0
                        ? 'linear-gradient(135deg, #F97316 0%, #EA580C 100%)'
                        : 'linear-gradient(135deg, #475569 0%, #334155 100%)',
                    'ltr' => true,
                ],
                [
                    'title' => 'دكاترة متاحين',
                    'value' => (string) $availableDoctors,
                    'subtitle' => 'الأطباء المتاحون للحجز حالياً',
                    'gradient' => 'linear-gradient(135deg, #8B5CF6 0%, #6D28D9 100%)',
                    'ltr' => false,
                ],
            ],
        ];
    }
}
