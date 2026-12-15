<?php

namespace App\Filament\Resources\Employees\RelationManagers;

use App\Models\EmployeePayroll;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PayrollsRelationManager extends RelationManager
{
    protected static string $relationship = 'payrolls';

    protected static ?string $title = 'سجل الرواتب الشهرية';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('month', 'desc')
            ->columns([
                TextColumn::make('month')
                    ->label('الشهر')
                    ->url(fn (EmployeePayroll $record): string => "/admin/employee-payrolls/{$record->id}")
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('base_salary_piasters')
                    ->label('الأساسي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('advances_piasters')
                    ->label('السلف')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('penalties_piasters')
                    ->label('الجزاءات')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('net_salary_piasters')
                    ->label('الصافي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->weight('bold'),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge(),
            ]);
    }
}
