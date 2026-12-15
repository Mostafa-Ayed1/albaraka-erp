<?php

namespace App\Filament\Resources\EmployeePayrolls;

use App\Enums\PayrollStatus;
use App\Filament\Resources\EmployeePayrolls\Actions\PayrollActions;
use App\Filament\Resources\EmployeePayrolls\Pages\ListEmployeePayrolls;
use App\Filament\Resources\EmployeePayrolls\Pages\ViewEmployeePayroll;
use App\Filament\Resources\EmployeePayrolls\RelationManagers\AdjustmentsRelationManager;
use App\Models\EmployeePayroll;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class EmployeePayrollResource extends Resource
{
    protected static ?string $model = EmployeePayroll::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'الموارد البشرية';

    protected static ?string $navigationLabel = 'الرواتب والسلف والجزاءات';

    protected static ?string $modelLabel = 'راتب شهر';

    protected static ?string $pluralModelLabel = 'الرواتب والسلف والجزاءات';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $currentMonth = now('Africa/Cairo')->format('Y-m');
        $count = EmployeePayroll::query()
            ->where('month', $currentMonth)
            ->where('status', PayrollStatus::Draft->value)
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('تفاصيل راتب الشهر')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('employee.name')->label('الموظف'),
                        TextEntry::make('employee.job_title')->label('الوظيفة'),
                        TextEntry::make('month')->label('الشهر')->extraAttributes(['dir' => 'ltr']),
                        TextEntry::make('base_salary_piasters')
                            ->label('الراتب الأساسي')
                            ->formatStateUsing(fn (int $state): string => Money::format($state)),
                        TextEntry::make('advances_piasters')
                            ->label('إجمالي السلف')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                        TextEntry::make('penalties_piasters')
                            ->label('إجمالي الجزاءات')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                        TextEntry::make('bonuses_piasters')
                            ->label('إجمالي المكافآت')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->color(fn (int $state): string => $state > 0 ? 'success' : 'gray'),
                        TextEntry::make('net_salary_piasters')
                            ->label('الصافي المتبقي')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->weight('bold')
                            ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger'),
                        TextEntry::make('status')->label('الحالة')->badge(),
                        TextEntry::make('payment_method')->label('طريقة الصرف')->badge()->placeholder('—'),
                        TextEntry::make('payment_reference')->label('رقم العملية')->placeholder('—'),
                        TextEntry::make('paid_at')->label('تاريخ الصرف')->dateTime('Y-m-d H:i')->placeholder('—'),
                        TextEntry::make('paidBy.name')->label('صُرف بواسطة')->placeholder('—'),
                        TextEntry::make('notes')->label('ملاحظات')->placeholder('—')->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('employee'))
            ->columns([
                TextColumn::make('employee.name')
                    ->label('الموظف')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('employee.job_title')
                    ->label('الوظيفة'),
                TextColumn::make('month')
                    ->label('الشهر')
                    ->sortable()
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('base_salary_piasters')
                    ->label('الراتب الأساسي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextColumn::make('advances_piasters')
                    ->label('السلف')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->color(fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('penalties_piasters')
                    ->label('الجزاءات')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
                TextColumn::make('bonuses_piasters')
                    ->label('المكافآت')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('net_salary_piasters')
                    ->label('الصافي المتبقي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->weight('bold')
                    ->color(fn (int $state): string => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('month')
                    ->label('الشهر')
                    ->options(function (): array {
                        $months = EmployeePayroll::query()
                            ->distinct()
                            ->orderByDesc('month')
                            ->pluck('month', 'month')
                            ->all();

                        $current = now('Africa/Cairo')->format('Y-m');
                        if (! isset($months[$current])) {
                            $months = [$current => $current] + $months;
                        }

                        return $months;
                    })
                    ->default(now('Africa/Cairo')->format('Y-m')),
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options(PayrollStatus::class),
            ])
            ->recordActions([
                PayrollActions::addAdvance(),
                PayrollActions::addPenalty(),
                PayrollActions::addBonus(),
                PayrollActions::settle(),
                ViewAction::make()->label('التفاصيل'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            AdjustmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployeePayrolls::route('/'),
            'view' => ViewEmployeePayroll::route('/{record}'),
        ];
    }
}
