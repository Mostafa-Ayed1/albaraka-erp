<?php

namespace App\Filament\Resources\Specialties\Tables;

use App\Models\Specialty;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class SpecialtiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->label('التخصص')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('consultation_fee_piasters')
                    ->label('سعر الكشف (أونلاين)')
                    ->formatStateUsing(fn (?int $state): string => $state !== null ? Money::format($state) : 'غير محدد')
                    ->badge()
                    ->color(fn (?int $state): string => $state !== null ? 'success' : 'gray')
                    ->sortable(),
                TextColumn::make('doctors_count')
                    ->label('عدد الأطباء')
                    ->counts('doctors')
                    ->sortable(),
                TextColumn::make('default_commission_percent')
                    ->label('نسبة / أجر الحالة')
                    ->state(fn (Specialty $record): string => $record->fixed_doctor_fee_piasters > 0
                        ? 'ثابت ' . Money::format($record->fixed_doctor_fee_piasters) . ' / حالة'
                        : (Money::formatPercent($record->default_commission_percent) . '%'))
                    ->badge()
                    ->color(fn (Specialty $record): string => $record->fixed_doctor_fee_piasters > 0 ? 'success' : 'info')
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('مفعل')
                    ->boolean(),
                TextColumn::make('sort_order')
                    ->label('الترتيب')
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                TrashedFilter::make()->label('المحذوفات'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
                ForceDeleteAction::make()->label('حذف نهائي'),
                RestoreAction::make()->label('استعادة'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                    RestoreBulkAction::make()->label('استعادة المحدد'),
                ]),
            ]);
    }
}
