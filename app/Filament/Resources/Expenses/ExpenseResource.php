<?php

namespace App\Filament\Resources\Expenses;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\EditExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\Expense;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
use UnitEnum;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'المستلزمات والمصروفات';

    protected static ?string $modelLabel = 'مصروف / مستلزمات';

    protected static ?string $pluralModelLabel = 'المستلزمات والمصروفات';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات المصروف / المستلزمات')
                    ->columns(2)
                    ->schema([
                        Select::make('category')
                            ->label('التصنيف')
                            ->options(ExpenseCategory::class)
                            ->default(ExpenseCategory::Supplies->value)
                            ->required(),
                        TextInput::make('title')
                            ->label('البيان / الصنف')
                            ->placeholder('جوانتي، سرنجات، مستلزمات أسنان، فاتورة كهرباء...')
                            ->required()
                            ->maxLength(180),
                        Select::make('amount_piasters')
                            ->label('المبلغ (ج.م)')
                            ->options(fn (?Expense $record): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $record?->amount_piasters))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->required()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state)),
                        DatePicker::make('expense_date')
                            ->label('التاريخ')
                            ->default(now('Africa/Cairo')->toDateString())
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
            ->defaultSort('expense_date', 'desc')
            ->columns([
                TextColumn::make('expense_date')
                    ->label('التاريخ')
                    ->date('Y-m-d')
                    ->sortable(),
                TextColumn::make('category')
                    ->label('التصنيف')
                    ->badge(),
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
                    ->label('التصنيف')
                    ->options(ExpenseCategory::class),
                TrashedFilter::make()->label('المحذوفات'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('أرشفة'),
                RestoreAction::make()->label('استعادة'),
            ]);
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
}
