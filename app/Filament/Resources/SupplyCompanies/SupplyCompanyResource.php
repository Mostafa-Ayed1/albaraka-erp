<?php

namespace App\Filament\Resources\SupplyCompanies;

use App\Filament\Resources\SupplyCompanies\Actions\SupplyCompanyActions;
use App\Filament\Resources\SupplyCompanies\Pages\CreateSupplyCompany;
use App\Filament\Resources\SupplyCompanies\Pages\EditSupplyCompany;
use App\Filament\Resources\SupplyCompanies\Pages\ListSupplyCompanies;
use App\Filament\Resources\SupplyCompanies\Pages\ViewSupplyCompany;
use App\Filament\Resources\SupplyCompanies\RelationManagers\TransactionsRelationManager;
use App\Models\SupplyCompany;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class SupplyCompanyResource extends Resource
{
    protected static ?string $model = SupplyCompany::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'شركات المستلزمات والتوريدات';

    protected static ?string $modelLabel = 'شركة مستلزمات وتوريدات';

    protected static ?string $pluralModelLabel = 'شركات المستلزمات والتوريدات';

    protected static ?int $navigationSort = 6;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات شركة المستلزمات والتوريدات')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('اسم الشركة / المورد')
                            ->required()
                            ->maxLength(160),
                        TextInput::make('contact_person')
                            ->label('اسم المسؤول (اختياري)')
                            ->maxLength(120),
                        TextInput::make('phone')
                            ->label('رقم الهاتف')
                            ->tel()
                            ->extraAttributes(['dir' => 'ltr'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? PhoneNormalizer::normalize($state) : null)
                            ->maxLength(20),
                        Toggle::make('is_active')
                            ->label('نشطة')
                            ->default(true),
                        Textarea::make('notes')
                            ->label('ملاحظات')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('مستحق مبدئي / فاتورة أولى على الحساب (اختياري)')
                    ->description('يمكنك إضافة المبلغ المستحق للشركة الآن أو إضافته لاحقاً مع كل عملية شراء جديدة.')
                    ->columns(3)
                    ->visible(fn (?string $operation): bool => $operation === 'create')
                    ->schema([
                        TextInput::make('opening_amount_egp')
                            ->label('المبلغ المستحق للشركة (ج.م)')
                            ->numeric()
                            ->minValue(0.01)
                            ->step('any')
                            ->suffix('ج.م')
                            ->placeholder('اتركه فارغاً إذا كان الحساب صفر')
                            ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: false))
                            ->dehydrated(false),
                        TextInput::make('opening_description')
                            ->label('بيان الفاتورة المبدئية')
                            ->placeholder('مثال: رصيد افتتاحي / فاتورة توريد أولى')
                            ->maxLength(255)
                            ->dehydrated(false),
                        TextInput::make('opening_reference')
                            ->label('رقم الفاتورة (اختياري)')
                            ->maxLength(100)
                            ->dehydrated(false),
                    ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('الحساب التراكمي لشركة المستلزمات والتوريدات')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('name')->label('اسم الشركة'),
                        TextEntry::make('phone')->label('الهاتف')->placeholder('—')->extraAttributes(['dir' => 'ltr']),
                        TextEntry::make('contact_person')->label('المسؤول')->placeholder('—'),
                        TextEntry::make('total_billed_piasters')
                            ->label('إجمالي الفواتير (المستحق)')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->weight('bold'),
                        TextEntry::make('total_paid_piasters')
                            ->label('إجمالي المدفوع')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->color('success'),
                        TextEntry::make('balance_piasters')
                            ->label('المتبقي للشركة')
                            ->formatStateUsing(fn (int $state): string => Money::format($state))
                            ->weight('bold')
                            ->color(fn (int $state): string => $state > 0 ? 'danger' : 'success'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('اسم الشركة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('الهاتف')
                    ->placeholder('—')
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('contact_person')
                    ->label('المسؤول')
                    ->placeholder('—'),
                TextColumn::make('total_billed_piasters')
                    ->label('إجمالي المستحق')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->sortable(),
                TextColumn::make('total_paid_piasters')
                    ->label('المدفوع')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->color('success')
                    ->sortable(),
                TextColumn::make('balance_piasters')
                    ->label('المتبقي للشركة')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->weight('bold')
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'success')
                    ->sortable(),
                ToggleColumn::make('is_active')
                    ->label('نشطة'),
            ])
            ->recordActions([
                SupplyCompanyActions::addCharge(),
                SupplyCompanyActions::pay(),
                ViewAction::make()->label('كشف الحساب'),
                EditAction::make()->label('تعديل'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplyCompanies::route('/'),
            'create' => CreateSupplyCompany::route('/create'),
            'view' => ViewSupplyCompany::route('/{record}'),
            'edit' => EditSupplyCompany::route('/{record}/edit'),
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
