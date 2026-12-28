<?php

namespace App\Filament\Widgets;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\Actions\AppointmentActions;
use App\Models\Appointment;
use App\Support\Money;
use App\Support\SlotFormatter;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestPendingAppointments extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'أحدث حجوزات الموقع بانتظار التأكيد';

    public function table(Table $table): Table
    {
        $user = auth()->user();
        $query = Appointment::query()
            ->with(['doctor', 'items'])
            ->where('status', AppointmentStatus::Pending->value)
            ->where('source', AppointmentSource::Website->value)
            ->latest('id')
            ->limit(5);

        if ($user) {
            $user->scopeAccessibleAppointments($query);
        }

        return $table
            ->query($query)
            ->paginated(false)
            ->columns([
                TextColumn::make('booking_code')
                    ->label('الكود')
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('queue_number')
                    ->label('الدور')
                    ->badge()
                    ->color('info'),
                TextColumn::make('patient_name')
                    ->label('المريض'),
                TextColumn::make('patient_phone')
                    ->label('الموبايل')
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('doctor_or_items')
                    ->label('الطبيب / الخدمة')
                    ->getStateUsing(fn (Appointment $record): string => $record->doctor
                        ? $record->doctor->name
                        : ($record->items->pluck('item_name_snapshot')->implode('، ') ?: '—')),
                TextColumn::make('appointment_date')
                    ->label('التاريخ')
                    ->date('Y-m-d'),
                TextColumn::make('total_piasters')
                    ->label('المبلغ المطلوب')
                    ->weight('bold')
                    ->color('primary')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('preferred_payment_method')
                    ->label('طريقة الدفع')
                    ->badge()
                    ->placeholder('—'),
                TextColumn::make('payment_reference_note')
                    ->label('مرجع التحويل')
                    ->placeholder('—'),
            ])
            ->recordActions([
                AppointmentActions::confirm(),
            ]);
    }
}
