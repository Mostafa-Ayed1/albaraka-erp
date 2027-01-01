<?php

namespace App\Filament\Resources\SupplyCompanies\RelationManagers;

use App\Enums\SupplyCompanyTransactionKind;
use App\Models\SupplyCompanyTransaction;
use App\Services\SupplyCompanyService;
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

    protected static ?string $title = 'كشف الحساب التراكمي (الفواتير والمدفوعات)';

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
                    ->label('رقم الفاتورة / العملية')
                    ->placeholder('—'),
                TextColumn::make('recordedBy.name')
                    ->label('بواسطة'),
            ])
            ->recordActions([
                Action::make('cancel_transaction')
                    ->label('إلغاء')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->requiresConfirmation()
                    ->modalHeading(fn (SupplyCompanyTransaction $record): string => $record->kind === SupplyCompanyTransactionKind::Payment
                        ? 'تأكيد إلغاء الدفعة'
                        : 'تأكيد إلغاء الفاتورة')
                    ->modalDescription(fn (SupplyCompanyTransaction $record): string => $record->kind === SupplyCompanyTransactionKind::Payment
                        ? 'سيتم إلغاء الدفعة وحذف قيد المصروف المرتبط بها وإرجاع المبلغ للمتبقي على الشركة.'
                        : 'سيتم حذف الفاتورة وتحديث إجمالي المستحق للشركة.')
                    ->modalSubmitActionLabel('تأكيد الإلغاء')
                    ->visible(function (SupplyCompanyTransaction $record): bool {
                        if ($record->kind === SupplyCompanyTransactionKind::Reversal) {
                            return false;
                        }

                        $user = auth()->user();
                        if (! $user) {
                            return false;
                        }

                        if ($record->kind === SupplyCompanyTransactionKind::Payment) {
                            return $user->can('supply_companies.pay')
                                || $user->can('supply_companies.manage')
                                || $user->hasRole('owner');
                        }

                        return $user->can('supply_companies.manage') || $user->hasRole('owner');
                    })
                    ->action(function (SupplyCompanyTransaction $record, Action $action): void {
                        try {
                            app(SupplyCompanyService::class)->cancelTransaction($record, auth()->user());
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title($e->getMessage() ?: 'تعذر إلغاء الحركة')
                                ->danger()
                                ->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()
                            ->title('تم إلغاء الحركة وتحديث رصيد الشركة بنجاح')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
