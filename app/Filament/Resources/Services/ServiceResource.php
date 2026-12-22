<?php

namespace App\Filament\Resources\Services;

use App\Enums\ServiceType;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\Service;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?string $navigationLabel = 'الأشعة والتحاليل والباقات';

    protected static ?string $modelLabel = 'خدمة أشعة / تحليل';

    protected static ?string $pluralModelLabel = 'الأشعة والتحاليل والباقات';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الأشعة / التحليل / الباقة')
                    ->columns(2)
                    ->schema([
                        Select::make('type')
                            ->label('النوع')
                            ->options(ServiceType::class)
                            ->required()
                            ->default(ServiceType::Lab->value),
                        TextInput::make('name')
                            ->label('الاسم')
                            ->required()
                            ->maxLength(160),
                        Select::make('price_piasters')
                            ->label('السعر الحالي (ج.م)')
                            ->options(fn (?Service $record): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $record?->price_piasters))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->required()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state)),
                        Select::make('orig_price_piasters')
                            ->label('السعر قبل الخصم (ج.م) — اختياري')
                            ->options(fn (?Service $record): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record?->orig_price_piasters))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->formatStateUsing(fn (?int $state): string => $state !== null ? Money::toEgpInput($state) : '0')
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state)),
                        TextInput::make('tests_count')
                            ->label('عدد التحاليل')
                            ->numeric()
                            ->nullable()
                            ->minValue(1),
                        TextInput::make('fasting_hours')
                            ->label('ساعات الصيام')
                            ->numeric()
                            ->default(0)
                            ->minValue(0),
                        TextInput::make('sample_type')
                            ->label('نوع العينة')
                            ->default('دم')
                            ->required(),
                        TextInput::make('turnaround')
                            ->label('موعد النتيجة')
                            ->default('نفس اليوم')
                            ->required(),
                        Toggle::make('is_featured')
                            ->label('مميز')
                            ->default(false),
                        Toggle::make('is_active')
                            ->label('مفعل')
                            ->default(true),
                        Textarea::make('details')
                            ->label('التفاصيل')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('النوع')
                    ->badge(),
                TextColumn::make('price_piasters')
                    ->label('السعر')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->sortable(),
                TextColumn::make('fasting_hours')
                    ->label('الصيام')
                    ->formatStateUsing(fn (int $state): string => $state > 0 ? "{$state} ساعة" : 'بدون صيام'),
                IconColumn::make('is_featured')
                    ->label('مميز')
                    ->boolean(),
                ToggleColumn::make('is_active')
                    ->label('مفعل'),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('النوع')
                    ->options(ServiceType::class),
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
            'index' => ListServices::route('/'),
            'create' => CreateService::route('/create'),
            'edit' => EditService::route('/{record}/edit'),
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
