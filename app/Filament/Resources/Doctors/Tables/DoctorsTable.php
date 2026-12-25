<?php

namespace App\Filament\Resources\Doctors\Tables;

use App\Models\Doctor;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class DoctorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('photo')
                    ->label('الصورة')
                    ->disk('public')
                    ->circular(),
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('specialty.name')
                    ->label('التخصص')
                    ->sortable(),
                TextColumn::make('fee_piasters')
                    ->label('سعر الكشف الافتراضي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('schedule_summary')
                    ->label('المواعيد')
                    ->getStateUsing(fn (Doctor $record): string => $record->scheduleText())
                    ->wrap(),
                ToggleColumn::make('is_available')
                    ->label('متاح'),
            ])
            ->filters([
                SelectFilter::make('specialty_id')
                    ->label('التخصص')
                    ->relationship('specialty', 'name'),
                TernaryFilter::make('is_available')
                    ->label('الحالة')
                    ->trueLabel('متاح')
                    ->falseLabel('غير متاح'),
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
                    ForceDeleteBulkAction::make()->label('حذف نهائي للمحدد'),
                    RestoreBulkAction::make()->label('استعادة المحدد'),
                ]),
            ]);
    }
}
