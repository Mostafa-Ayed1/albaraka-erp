<?php

namespace App\Filament\Resources\Expenses;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\Employee;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\SupplyCompany;
use App\Services\PayrollService;
use App\Services\SupplyCompanyService;
use App\Support\Money;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'المستلزمات والمصروفات';

    protected static ?string $modelLabel = 'مصروف / سلفة';

    protected static ?string $pluralModelLabel = 'المستلزمات والمصروفات';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات المستلزمات والمصروفات')
                    ->columns(2)
                    ->schema([
                        Radio::make('category')
                            ->label('النوع')
                            ->options(function (?Expense $record): array {
                                $base = [
                                    ExpenseCategory::PettyCash->value => ExpenseCategory::PettyCash->getLabel(),
                                    ExpenseCategory::EmployeeAdvance->value => ExpenseCategory::EmployeeAdvance->getLabel(),
                                    ExpenseCategory::Supplies->value => 'سداد شركة مستلزمات وتوريدات',
                                ];
                                if ($record && $record->category && ! isset($base[$record->category->value])) {
                                    $base[$record->category->value] = $record->category->getLabel();
                                }

                                return $base;
                            })
                            ->inline()
                            ->default(ExpenseCategory::PettyCash->value)
                            ->disabled(fn (?string $operation): bool => $operation === 'edit')
                            ->dehydrated()
                            ->required()
                            ->live()
                            ->columnSpanFull(),

                        Select::make('supply_company_id')
                            ->label('شركة المستلزمات / التوريدات')
                            ->options(fn (): array => SupplyCompany::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->visible(fn (Get $get): bool => self::categoryValue($get) === ExpenseCategory::Supplies->value)
                            ->required(fn (Get $get): bool => self::categoryValue($get) === ExpenseCategory::Supplies->value)
                            ->helperText(function (Get $get): ?string {
                                $companyId = $get('supply_company_id');
                                if (! $companyId) {
                                    return null;
                                }
                                $balance = (int) (SupplyCompany::query()->whereKey($companyId)->value('balance_piasters') ?? 0);
                                if ($balance < 0) {
                                    return 'رصيد دائن (مدفوع بالزيادة) لدى الشركة: ' . Money::format(abs($balance));
                                }

                                return 'المتبقي المستحق للشركة: ' . Money::format($balance);
                            }),

                        Select::make('employee_id')
                            ->label('الموظف')
                            ->options(fn (): array => Employee::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->visible(fn (Get $get): bool => self::categoryValue($get) === ExpenseCategory::EmployeeAdvance->value)
                            ->required(fn (Get $get): bool => self::categoryValue($get) === ExpenseCategory::EmployeeAdvance->value)
                            ->helperText(function (Get $get): ?string {
                                $empId = $get('employee_id');
                                if (! $empId) {
                                    return null;
                                }
                                $date = $get('expense_date') ?: now('Africa/Cairo')->toDateString();
                                $month = Carbon::parse($date, 'Africa/Cairo')->format('Y-m');
                                $payroll = EmployeePayroll::query()
                                    ->where('employee_id', $empId)
                                    ->where('month', $month)
                                    ->first();
                                $remaining = $payroll
                                    ? $payroll->net_salary_piasters
                                    : (int) (Employee::query()->whereKey($empId)->value('base_salary_piasters') ?? 0);

                                return "المتبقي المتاح من راتب شهر {$month}: " . Money::format($remaining);
                            }),

                        TextInput::make('title')
                            ->label(fn (Get $get): string => match (self::categoryValue($get)) {
                                ExpenseCategory::EmployeeAdvance->value => 'سبب السلفة (اختياري)',
                                ExpenseCategory::Supplies->value => 'بيان الدفعة (اختياري)',
                                default => 'البيان / الصنف',
                            })
                            ->placeholder(fn (Get $get): string => match (self::categoryValue($get)) {
                                ExpenseCategory::EmployeeAdvance->value => 'مثال: سلفة طارئة...',
                                ExpenseCategory::Supplies->value => 'مثال: دفعة من حساب فاتورة المستلزمات...',
                                default => 'مستلزمات، ضيافة، أدوات نظافة، صيانة بسيطة...',
                            })
                            ->required(fn (Get $get): bool => ! in_array(
                                self::categoryValue($get),
                                [ExpenseCategory::EmployeeAdvance->value, ExpenseCategory::Supplies->value],
                                true
                            ))
                            ->maxLength(180),

                        TextInput::make('amount_piasters')
                            ->label('المبلغ (ج.م)')
                            ->numeric()
                            ->minValue(0.01)
                            ->step('any')
                            ->suffix('ج.م')
                            ->placeholder('اكتب أو اختر...')
                            ->datalist(function (Get $get, ?Expense $record): array {
                                $extra = $record?->amount_piasters;
                                if ($extra === null && self::categoryValue($get) === ExpenseCategory::Supplies->value && $get('supply_company_id')) {
                                    $bal = (int) (SupplyCompany::query()->whereKey($get('supply_company_id'))->value('balance_piasters') ?? 0);
                                    if ($bal > 0) {
                                        $extra = $bal;
                                    }
                                }

                                return Money::egpDatalistOptions(allowZero: false, extraPiasters: $extra);
                            })
                            ->required()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state))
                            ->rules([
                                fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                    if (self::categoryValue($get) !== ExpenseCategory::EmployeeAdvance->value) {
                                        return;
                                    }
                                    $empId = $get('employee_id');
                                    if (! $empId) {
                                        return;
                                    }
                                    $amountPiasters = Money::toPiasters($value);
                                    $date = $get('expense_date') ?: now('Africa/Cairo')->toDateString();
                                    $month = Carbon::parse($date, 'Africa/Cairo')->format('Y-m');
                                    $payroll = EmployeePayroll::query()
                                        ->where('employee_id', $empId)
                                        ->where('month', $month)
                                        ->first();
                                    $remaining = $payroll
                                        ? $payroll->net_salary_piasters
                                        : (int) (Employee::query()->whereKey($empId)->value('base_salary_piasters') ?? 0);

                                    if ($amountPiasters > $remaining) {
                                        $fail('مبلغ السلفة أكبر من المتبقي من راتب هذا الشهر.');
                                    }
                                },
                            ]),

                        DatePicker::make('expense_date')
                            ->label('التاريخ')
                            ->default(now('Africa/Cairo')->toDateString())
                            ->live()
                            ->required(),

                        Select::make('payment_method')
                            ->label('طريقة الدفع')
                            ->options(PaymentMethod::class)
                            ->default(PaymentMethod::Cash->value)
                            ->required()
                            ->live(),

                        TextInput::make('reference')
                            ->label('رقم العملية / الفاتورة')
                            ->visible(fn (Get $get): bool => filled($get('payment_method'))
                                && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                            ->required(fn (Get $get): bool => filled($get('payment_method'))
                                && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value)),

                        Textarea::make('notes')
                            ->label('ملاحظات')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'supplyCompany', 'recordedBy']))
            ->columns([
                TextColumn::make('expense_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('category')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('employee.name')
                    ->label('الموظف')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('supplyCompany.name')
                    ->label('شركة التوريدات')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('title')
                    ->label('البيان')
                    ->searchable()
                    ->limit(50),
                TextColumn::make('amount_piasters')
                    ->label('المبلغ')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->sortable(),
                TextColumn::make('payment_method')
                    ->label('طريقة الدفع')
                    ->badge(),
                TextColumn::make('recordedBy.name')
                    ->label('سُجل بواسطة'),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('النوع')
                    ->options([
                        ExpenseCategory::PettyCash->value => ExpenseCategory::PettyCash->getLabel(),
                        ExpenseCategory::EmployeeAdvance->value => ExpenseCategory::EmployeeAdvance->getLabel(),
                        ExpenseCategory::Supplies->value => ExpenseCategory::Supplies->getLabel(),
                        ExpenseCategory::Maintenance->value => ExpenseCategory::Maintenance->getLabel(),
                        ExpenseCategory::Utilities->value => ExpenseCategory::Utilities->getLabel(),
                        ExpenseCategory::Other->value => ExpenseCategory::Other->getLabel(),
                    ]),
                TrashedFilter::make()->label('المحذوفات'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                self::makeCancelAction(),
                RestoreAction::make()
                    ->label('استعادة')
                    ->visible(fn (Expense $record): bool => $record->trashed()
                        && $record->employee_adjustment_id === null
                        && $record->supply_company_transaction_id === null),
            ]);
    }

    public static function makeCancelAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('إلغاء')
            ->icon(Heroicon::OutlinedXCircle)
            ->modalHeading('تأكيد إلغاء المصروف / السلفة')
            ->modalDescription('سيتم إلغاء هذا السجل وإرجاع أي سلفة مرتبطة لراتب الموظف أو أي دفعة مرتبطة لحساب شركة المستلزمات.')
            ->modalSubmitActionLabel('تأكيد الإلغاء')
            ->successNotificationTitle('تم إلغاء السجل بنجاح')
            ->using(function (Expense $record, DeleteAction $action): bool {
                try {
                    if ($record->employee_adjustment_id !== null) {
                        app(PayrollService::class)->cancelExpenseAdvance($record, auth()->user());

                        return true;
                    }

                    if ($record->supply_company_transaction_id !== null) {
                        app(SupplyCompanyService::class)->cancelExpensePayment($record, auth()->user());

                        return true;
                    }

                    return (bool) $record->delete();
                } catch (ValidationException|\Throwable $e) {
                    Notification::make()
                        ->title($e->getMessage() ?: 'تعذر الإلغاء')
                        ->danger()
                        ->send();
                    $action->halt();

                    return false;
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExpenses::route('/'),
            'create' => CreateExpense::route('/create'),
            'edit' => EditExpense::route('/{record}/edit'),
        ];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    protected static function categoryValue(Get $get): ?string
    {
        $cat = $get('category');

        return $cat instanceof ExpenseCategory ? $cat->value : $cat;
    }
}
