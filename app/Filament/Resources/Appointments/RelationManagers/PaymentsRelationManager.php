<?php

namespace App\Filament\Resources\Appointments\RelationManagers;

use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'سجل المدفوعات والاستردادات';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('paid_at', 'desc')
            ->columns([
                TextColumn::make('paid_at')
                    ->label('التاريخ والوقت')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('amount_piasters')
                    ->label('المبلغ')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->summarize(
                        Summarizer::make()
                            ->label('ملخص الحجز')
                            ->using(function (Builder $query): string {
                                $owner = $this->getOwnerRecord();

                                return sprintf(
                                    'الإجمالي: %s · المدفوع: %s · المتبقي: %s',
                                    Money::format($owner->total_piasters),
                                    Money::format($owner->paid_piasters),
                                    Money::format($owner->remaining_piasters),
                                );
                            })
                    ),
                TextColumn::make('method')
                    ->label('الطريقة')
                    ->badge(),
                TextColumn::make('reference')
                    ->label('رقم العملية')
                    ->placeholder('—'),
                TextColumn::make('receivedBy.name')
                    ->label('الموظف'),
                TextColumn::make('note')
                    ->label('ملاحظة')
                    ->placeholder('—'),
            ]);
    }
}
