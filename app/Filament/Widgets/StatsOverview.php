<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Payment;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $today = today('Africa/Cairo')->toDateString();
        $user = auth()->user();

        $todayBookingsQuery = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value);
        if ($user) {
            $user->scopeAccessibleAppointments($todayBookingsQuery);
        }
        $todayBookings = $todayBookingsQuery->count();

        $pendingQuery = Appointment::query()
            ->where('status', AppointmentStatus::Pending->value);
        if ($user) {
            $user->scopeAccessibleAppointments($pendingQuery);
        }
        $pendingCount = $pendingQuery->count();

        $cashNet = (int) Payment::query()
            ->whereDate('paid_at', $today)
            ->where('method', PaymentMethod::Cash->value)
            ->when(
                $user && $user->hasWorkstationRestrictions(),
                fn ($q) => $q->whereHas('appointment', fn ($aq) => $user->scopeAccessibleAppointments($aq)),
            )
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net", [PaymentKind::Payment->value])
            ->value('net');

        $electronicNet = (int) Payment::query()
            ->whereDate('paid_at', $today)
            ->whereIn('method', [PaymentMethod::Card->value, PaymentMethod::Wallet->value, PaymentMethod::Instapay->value])
            ->when(
                $user && $user->hasWorkstationRestrictions(),
                fn ($q) => $q->whereHas('appointment', fn ($aq) => $user->scopeAccessibleAppointments($aq)),
            )
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net", [PaymentKind::Payment->value])
            ->value('net');

        $todayRemainingQuery = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value);
        if ($user) {
            $user->scopeAccessibleAppointments($todayRemainingQuery);
        }
        $todayRemaining = (int) $todayRemainingQuery
            ->selectRaw('COALESCE(SUM(total_piasters - paid_piasters), 0) as rem')
            ->value('rem');

        $allowedSpecialties = $user?->allowedSpecialtyIds();
        $availableDoctors = Doctor::query()
            ->where('is_available', true)
            ->when($allowedSpecialties !== null, fn ($q) => $q->whereIn('specialty_id', empty($allowedSpecialties) ? [0] : $allowedSpecialties))
            ->count();

        return [
            Stat::make('حجوزات اليوم', $todayBookings)
                ->color('primary'),
            Stat::make('بانتظار التأكيد', $pendingCount)
                ->color($pendingCount > 0 ? 'warning' : 'success'),
            Stat::make('المحصّل اليوم', Money::format($cashNet + $electronicNet))
                ->description('نقدي: ' . Money::format($cashNet) . ' · إلكتروني: ' . Money::format($electronicNet))
                ->color('success'),
            Stat::make('المتبقي لحجوزات اليوم', Money::format($todayRemaining))
                ->color($todayRemaining > 0 ? 'danger' : 'success'),
            Stat::make('دكاترة متاحين', $availableDoctors)
                ->color('info'),
        ];
    }
}
