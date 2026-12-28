<?php

namespace App\Filament\Resources\DentalLabs\RelationManagers;

use App\Enums\DentalLabTransactionKind;
use App\Models\DentalLabTransaction;
use App\Services\DentalLabService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static ?string $title = 'كشف الحساب التراكمي (التركيبات والمدفوعات)';

    public function isReadOnly(): bool
    {
        return false;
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
            ])
            ->recordActions([
                Action::make('cancel_payment')
                    ->label('إلغاء')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->requiresConfirmation()
                    ->modalHeading('تأكيد إلغاء الدفعة')
                    ->modalSubmitActionLabel('تأكيد الإلغاء')
                    ->visible(fn (DentalLabTransaction $record): bool => $record->kind === DentalLabTransactionKind::Payment
                        && (auth()->user()?->can('dental_labs.pay') || (auth()->user()?->roles()->exists() ?? false)))
                    ->action(function (DentalLabTransaction $record, Action $action): void {
                        try {
                            app(DentalLabService::class)->cancelLabPayment($record, auth()->user());
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title($e->getMessage() ?: 'تعذر إلغاء الدفعة')
                                ->danger()
                                ->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()
                            ->title('تم إلغاء الدفعة وتحديث رصيد الشركة بنجاح')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
