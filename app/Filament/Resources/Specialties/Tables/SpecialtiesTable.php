<?php

namespace App\Filament\Resources\Specialties\Tables;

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
                TextColumn::make('doctors_count')
                    ->label('عدد الأطباء')
                    ->counts('doctors')
                    ->sortable(),
                TextColumn::make('default_commission_percent')
                    ->label('نسبة الطبيب')
                    ->formatStateUsing(fn (?int $state): string => ($state ?? 0) . '%')
                    ->badge()
                    ->color('info')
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
