<?php

namespace App\Filament\Resources\EmployeePayrolls\RelationManagers;

use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AdjustmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'adjustments';

    protected static ?string $title = 'سجل السلف والجزاءات والمكافآت';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_on', 'desc')
            ->columns([
                TextColumn::make('occurred_on')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('amount_piasters')
                    ->label('المبلغ')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('reason')
                    ->label('السبب')
                    ->wrap(),
                TextColumn::make('recordedBy.name')
                    ->label('سُجل بواسطة'),
            ]);
    }
}
