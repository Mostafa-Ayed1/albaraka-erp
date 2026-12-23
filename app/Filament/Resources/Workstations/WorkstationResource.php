<?php

namespace App\Filament\Resources\Workstations;

use App\Filament\Resources\Workstations\Pages\CreateWorkstation;
use App\Filament\Resources\Workstations\Pages\EditWorkstation;
use App\Filament\Resources\Workstations\Pages\ListWorkstations;
use App\Models\Workstation;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class WorkstationResource extends Resource
{
    protected static ?string $model = Workstation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static ?string $navigationLabel = 'الأجهزة والعيادات';

    protected static ?string $modelLabel = 'جهاز';

    protected static ?string $pluralModelLabel = 'الأجهزة والعيادات';

    protected static ?int $navigationSort = 9;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الجهاز والعيادات المختصة')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('اسم الجهاز')
                            ->placeholder('مثال: جهاز الدور الثاني — استقبال 1')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('floor')
                            ->label('الدور / المكان')
                            ->placeholder('مثال: الدور الأول، الدور الثاني')
                            ->maxLength(80),
                        TextInput::make('code')
                            ->label('كود الجهاز (اختياري)')
                            ->placeholder('PC-01')
                            ->extraAttributes(['dir' => 'ltr'])
                            ->unique(ignoreRecord: true)
                            ->maxLength(40),
                        Toggle::make('is_active')
                            ->label('الجهاز مفعل')
                            ->default(true)
                            ->inline(false),
                        Select::make('specialties')
                            ->label('العيادات / التخصصات المختص بها الجهاز')
                            ->relationship('specialties', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('اختر العيادات التي يخدمها هذا الجهاز.')
                            ->columnSpanFull(),
                        Toggle::make('allow_lab')
                            ->label('يشمل الأشعة والتحاليل والسحب المنزلي')
                            ->default(true)
                            ->inline(false),
                        Toggle::make('allow_emergency')
                            ->label('يشمل عيادة الطوارئ')
                            ->default(true)
                            ->inline(false),
                        Select::make('users')
                            ->label('المستخدمين المصرح لهم بهذا الجهاز')
                            ->relationship('users', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('يمكن ربط المستخدمين من هنا أو من صفحة المستخدمين والصلاحيات.')
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('ملاحظات (اختياري)')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')
                    ->label('اسم الجهاز')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('floor')
                    ->label('الدور')
                    ->placeholder('—')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label('الكود')
                    ->placeholder('—')
                    ->extraAttributes(['dir' => 'ltr'])
                    ->searchable(),
                TextColumn::make('specialties.name')
                    ->label('العيادات المختصة')
                    ->badge()
                    ->placeholder('لا توجد عيادات محددة'),
                TextColumn::make('users.name')
                    ->label('المستخدمين')
                    ->badge()
                    ->color('info')
                    ->placeholder('—'),
                IconColumn::make('allow_lab')
                    ->label('معمل')
                    ->boolean(),
                IconColumn::make('allow_emergency')
                    ->label('طوارئ')
                    ->boolean(),
                IconColumn::make('is_active')
                    ->label('مفعل')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('الحالة'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWorkstations::route('/'),
            'create' => CreateWorkstation::route('/create'),
            'edit' => EditWorkstation::route('/{record}/edit'),
        ];
    }
}
