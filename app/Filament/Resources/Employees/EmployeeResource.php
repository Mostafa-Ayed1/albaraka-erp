<?php

namespace App\Filament\Resources\Employees;

use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\Employees\RelationManagers\PayrollsRelationManager;
use App\Models\Employee;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'الموارد البشرية';

    protected static ?string $navigationLabel = 'الموظفين';

    protected static ?string $modelLabel = 'موظف';

    protected static ?string $pluralModelLabel = 'الموظفين';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الموظف')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('اسم الموظف')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('job_title')
                            ->label('الوظيفة')
                            ->placeholder('استقبال / تمريض / معمل / أمن / نظافة')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('phone')
                            ->label('رقم الموبايل')
                            ->tel()
                            ->extraAttributes(['dir' => 'ltr'])
                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? PhoneNormalizer::normalize($state) : null)
                            ->maxLength(20),
                        TextInput::make('base_salary_piasters')
                            ->label('الراتب الأساسي الشهري (ج.م)')
                            ->numeric()
                            ->minValue(0.01)
                            ->step('any')
                            ->suffix('ج.م')
                            ->placeholder('اكتب أو اختر...')
                            ->datalist(fn (?Employee $record): array => Money::egpDatalistOptions(allowZero: false, extraPiasters: $record?->base_salary_piasters))
                            ->required()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state)),
                        DatePicker::make('hire_date')
                            ->label('تاريخ التعيين'),
                        TextInput::make('national_id')
                            ->label('الرقم القومي (اختياري)')
                            ->maxLength(20),
                        Select::make('user_id')
                            ->label('حساب النظام المرتبط (اختياري)')
                            ->relationship('user', 'name')
                            ->searchable()
                            ->preload()
                            ->nullable(),
                        Toggle::make('is_active')
                            ->label('موظف نشط')
                            ->default(true),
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
            ->columns([
                TextColumn::make('name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('job_title')
                    ->label('الوظيفة')
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('الموبايل')
                    ->placeholder('—')
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('base_salary_piasters')
                    ->label('الراتب الأساسي')
                    ->formatStateUsing(fn (int $state): string => Money::format($state))
                    ->sortable(),
                ToggleColumn::make('is_active')
                    ->label('نشط'),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label('الحالة')
                    ->trueLabel('نشط')
                    ->falseLabel('غير نشط'),
                TrashedFilter::make()->label('المحذوفات'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('أرشفة'),
                RestoreAction::make()->label('استعادة'),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PayrollsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'edit' => EditEmployee::route('/{record}/edit'),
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
