<?php

namespace App\Filament\Resources\Patients\RelationManagers;

use App\Models\Appointment;
use App\Support\Money;
use App\Support\SlotFormatter;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AppointmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'appointments';

    protected static ?string $title = 'سجل الحجوزات';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('appointment_date', 'desc')
            ->columns([
                TextColumn::make('booking_code')
                    ->label('كود الحجز')
                    ->url(fn (Appointment $record): string => "/admin/appointments/{$record->id}")
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('type')->label('النوع')->badge(),
                TextColumn::make('doctor.name')->label('الطبيب')->placeholder('معمل'),
                TextColumn::make('appointment_date')->label('التاريخ')->date('Y-m-d'),
                TextColumn::make('slot_time')
                    ->label('الوقت')
                    ->formatStateUsing(fn (?string $state): string => SlotFormatter::toArabic12h($state)),
                TextColumn::make('total_piasters')
                    ->label('الإجمالي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('payment_status')->label('الدفع')->badge(),
                TextColumn::make('status')->label('الحالة')->badge(),
            ]);
    }
}
