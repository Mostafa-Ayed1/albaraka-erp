<?php

namespace App\Filament\Resources\EmployeePayrolls\RelationManagers;

use App\Enums\PayrollStatus;
use App\Models\EmployeeAdjustment;
use App\Services\PayrollService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AdjustmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'adjustments';

    protected static ?string $title = 'سجل السلف والجزاءات والمكافآت';

    public function isReadOnly(): bool
    {
        return false;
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
            ])
            ->recordActions([
                Action::make('cancel_adjustment')
                    ->label('إلغاء')
                    ->color('danger')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->requiresConfirmation()
                    ->modalHeading('تأكيد إلغاء السلفة / التسوية')
                    ->modalSubmitActionLabel('تأكيد الإلغاء')
                    ->visible(fn (): bool => $this->getOwnerRecord()->status !== PayrollStatus::Paid
                        && (auth()->user()?->can('payroll.manage') ?? false))
                    ->action(function (EmployeeAdjustment $record, Action $action): void {
                        try {
                            app(PayrollService::class)->cancelAdjustment($record, auth()->user());
                        } catch (\Throwable $e) {
                            Notification::make()
                                ->title($e->getMessage() ?: 'تعذر الإلغاء')
                                ->danger()
                                ->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()
                            ->title('تم إلغاء البند وتحديث صافي الراتب')
                            ->success()
                            ->send();
                    }),
            ]);
    }
}
