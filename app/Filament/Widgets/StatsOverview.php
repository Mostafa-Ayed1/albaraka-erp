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

        $todayBookings = Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->count();

        $pendingCount = Appointment::query()
            ->where('status', AppointmentStatus::Pending->value)
            ->count();

        $cashNet = (int) Payment::query()
            ->whereDate('paid_at', $today)
            ->where('method', PaymentMethod::Cash->value)
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net", [PaymentKind::Payment->value])
            ->value('net');

        $electronicNet = (int) Payment::query()
            ->whereDate('paid_at', $today)
            ->whereIn('method', [PaymentMethod::Card->value, PaymentMethod::Wallet->value, PaymentMethod::Instapay->value])
            ->selectRaw("COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net", [PaymentKind::Payment->value])
            ->value('net');

        $todayRemaining = (int) Appointment::query()
            ->whereDate('appointment_date', $today)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->selectRaw('COALESCE(SUM(total_piasters - paid_piasters), 0) as rem')
            ->value('rem');

        $availableDoctors = Doctor::query()->where('is_available', true)->count();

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
