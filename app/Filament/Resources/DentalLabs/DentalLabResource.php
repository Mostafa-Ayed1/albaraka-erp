<?php

namespace App\Filament\Resources\DentalLabs;

use App\Enums\PartnerKind;
use App\Filament\Resources\DentalLabs\Actions\DentalLabActions;
use App\Filament\Resources\DentalLabs\Pages\CreateDentalLab;
use App\Filament\Resources\DentalLabs\Pages\EditDentalLab;
use App\Filament\Resources\DentalLabs\Pages\ListDentalLabs;
use App\Filament\Resources\DentalLabs\Pages\ViewDentalLab;
use App\Filament\Resources\DentalLabs\RelationManagers\TransactionsRelationManager;
use App\Models\DentalLab;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class DentalLabResource extends Resource
{
    protected static ?string $model = DentalLab::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'التركيبات والأشعة والمعامل الخارجية';

    protected static ?string $modelLabel = 'شركة / مركز خارجي';

    protected static ?string $pluralModelLabel = 'شركات التركيبات والأشعة والمعامل الخارجية';

    protected static ?int $navigationSort = 7;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الشركة / المركز الخارجي')
                    ->columns(2)
                    ->schema([
                        Select::make('kind')
                            ->label('النوع')
                            ->options(PartnerKind::class)
                            ->default(PartnerKind::Prosthetic->value)
                            ->required(),
                        TextInput::make('name')
                            ->label('اسم الشركة / المعمل')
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
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('الحساب التراكمي لشركة التركيبات')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('kind')->label('النوع')->badge(),
                        TextEntry::make('name')->label('الاسم'),
                        TextEntry::make('phone')->label('الهاتف')->placeholder('—')->extraAttributes(['dir' => 'ltr']),
                        TextEntry::make('contact_person')->label('المسؤول')->placeholder('—'),
                        TextEntry::make('total_billed_piasters')
                            ->label('إجمالي التركيبات (التوتال)')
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
                TextColumn::make('kind')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label('الهاتف')
                    ->placeholder('—')
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('total_billed_piasters')
                    ->label('إجمالي التركيبات')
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
            ->filters([
                SelectFilter::make('kind')
                    ->label('النوع')
                    ->options(PartnerKind::class),
            ])
            ->recordActions([
                DentalLabActions::pay(),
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
            'index' => ListDentalLabs::route('/'),
            'create' => CreateDentalLab::route('/create'),
            'view' => ViewDentalLab::route('/{record}'),
            'edit' => EditDentalLab::route('/{record}/edit'),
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
