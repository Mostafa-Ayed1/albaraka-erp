<?php

namespace App\Filament\Resources\Services;

use App\Enums\ServiceType;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Services\Pages\EditService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\Service;
use App\Models\Specialty;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ServiceResource extends Resource
{
    protected static ?string $model = Service::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $navigationLabel = 'الخدمات';

    protected static ?string $modelLabel = 'خدمة';

    protected static ?string $pluralModelLabel = 'الخدمات';

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الخدمة')
                    ->columns(2)
                    ->schema([
                        Select::make('specialty_id')
                            ->label('التخصص')
                            ->relationship(
                                name: 'specialty',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->orderBy('sort_order'),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                if (! $state) {
                                    return;
                                }
                                $spec = Specialty::query()->find($state, ['id', 'slug', 'name']);
                                if ($spec && ($spec->slug === 'khdmat-aaam' || $spec->name === 'خدمات عامة')) {
                                    $set('is_general', true);
                                }
                                if ($spec && ($spec->slug === 'supplies' || in_array($spec->name, ['المستلزمات', 'مستلزمات'], true))) {
                                    $set('is_supplies', true);
                                    $set('is_general', true);
                                }
                            }),
                        TextInput::make('name')
                            ->label('الخدمة')
                            ->required()
                            ->maxLength(160),
                        TextInput::make('price_piasters')
                            ->label('السعر (ج.م)')
                            ->numeric()
                            ->minValue(0.01)
                            ->step('any')
                            ->suffix('ج.م')
                            ->placeholder('اكتب أو اختر...')
                            ->datalist(fn (?Service $record): array => Money::egpDatalistOptions(allowZero: false, extraPiasters: $record?->price_piasters))
                            ->required()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state)),
                        TextInput::make('code')
                            ->label('الكود (اختياري)')
                            ->maxLength(60)
                            ->nullable(),
                        Toggle::make('is_general')
                            ->label('خدمة عامة (تضاف تلقائياً مع كل التخصصات)')
                            ->default(false)
                            ->helperText('أي خدمة تابعة لتخصص «خدمات عامة» أو «المستلزمات» أو مفعّل لها هذا الخيار تظهر في التخصصات.')
                            ->disabled(function (Get $get): bool {
                                if ((bool) $get('is_supplies')) {
                                    return true;
                                }
                                $specId = $get('specialty_id');
                                if (! $specId) {
                                    return false;
                                }

                                return Specialty::query()
                                    ->whereKey($specId)
                                    ->where(fn (Builder $q) => $q
                                        ->whereIn('slug', ['khdmat-aaam', 'supplies'])
                                        ->orWhereIn('name', ['خدمات عامة', 'المستلزمات', 'مستلزمات']))
                                    ->exists();
                            })
                            ->dehydrated(),
                        Toggle::make('is_supplies')
                            ->label('مستلزمات')
                            ->default(false)
                            ->live()
                            ->helperText('أي بند مستلزمات يضاف للفاتورة بسعره ويُستبعد تلقائياً من عمولة الطبيب.')
                            ->afterStateUpdated(function (Set $set, bool $state): void {
                                if ($state) {
                                    $set('is_general', true);
                                }
                            })
                            ->disabled(function (Get $get): bool {
                                $specId = $get('specialty_id');
                                if (! $specId) {
                                    return false;
                                }

                                return Specialty::query()
                                    ->whereKey($specId)
                                    ->where(fn (Builder $q) => $q
                                        ->where('slug', 'supplies')
                                        ->orWhereIn('name', ['المستلزمات', 'مستلزمات']))
                                    ->exists();
                            })
                            ->dehydrated(),
                        Toggle::make('is_active')
                            ->label('مفعل')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'asc')
            ->columns([
                TextColumn::make('code')
                    ->label('الكود')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('الخدمة')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('specialty.name')
                    ->label('التخصص')
                    ->badge()
                    ->placeholder('عام / غير محدد')
                    ->sortable(),
                TextColumn::make('price_piasters')
                    ->label('السعر')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->sortable(),
                IconColumn::make('is_general')
                    ->label('عامة للكل')
                    ->boolean()
                    ->toggleable(),
                IconColumn::make('is_supplies')
                    ->label('مستلزمات')
                    ->boolean()
                    ->toggleable(),
                ToggleColumn::make('is_active')
                    ->label('مفعل'),
            ])
            ->filters([
                SelectFilter::make('specialty_id')
                    ->label('التخصص')
                    ->relationship('specialty', 'name')
                    ->searchable()
                    ->preload(),
                TernaryFilter::make('is_general')
                    ->label('خدمات عامة')
                    ->trueLabel('عامة لكل التخصصات')
                    ->falseLabel('خاصة بتخصص'),
                TernaryFilter::make('is_supplies')
                    ->label('مستلزمات')
                    ->trueLabel('مستلزمات فقط')
                    ->falseLabel('خدمات طبية'),
                TernaryFilter::make('is_active')
                    ->label('الحالة')
                    ->trueLabel('مفعلة')
                    ->falseLabel('موقوفة'),
                TrashedFilter::make()->label('المحذوفات'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
                ForceDeleteAction::make()->label('حذف نهائي'),
                RestoreAction::make()->label('استعادة'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->label('حذف المحدد'),
                    ForceDeleteBulkAction::make()->label('حذف نهائي للمحدد'),
                    RestoreBulkAction::make()->label('استعادة المحدد'),
                ]),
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
