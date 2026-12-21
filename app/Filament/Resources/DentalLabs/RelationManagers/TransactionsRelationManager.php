<?php

namespace App\Filament\Resources\DentalLabs\RelationManagers;

use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static ?string $title = 'كشف الحساب التراكمي (التركيبات والمدفوعات)';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('التاريخ والوقت')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('amount_piasters')
                    ->label('المبلغ')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('description')
                    ->label('البيان')
                    ->wrap(),
                TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->badge()
                    ->placeholder('—'),
                TextColumn::make('reference')
                    ->label('رقم العملية')
                    ->placeholder('—'),
                TextColumn::make('recordedBy.name')
                    ->label('بواسطة'),
            ]);
    }
}
