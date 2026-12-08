<?php

namespace App\Filament\Resources\Specialties\Tables;

use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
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
                TextColumn::make('icon')
                    ->label('الأيقونة'),
                TextColumn::make('doctors_count')
                    ->label('عدد الأطباء')
                    ->counts('doctors')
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
                DeleteAction::make()->label('أرشفة'),
                RestoreAction::make()->label('استعادة'),
            ]);
    }
}
