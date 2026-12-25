<?php

namespace App\Filament\Resources\Users;

use App\Enums\WorkShift;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $navigationLabel = 'المستخدمين والصلاحيات';

    protected static ?string $modelLabel = 'مستخدم';

    protected static ?string $pluralModelLabel = 'المستخدمين';

    protected static ?int $navigationSort = 8;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات المستخدم')
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('الاسم')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('email')
                            ->label('البريد الإلكتروني')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true),
                        TextInput::make('password')
                            ->label('كلمة المرور')
                            ->password()
                            ->revealable()
                            ->required(fn (?string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Select::make('roles')
                            ->label('الدور')
                            ->relationship('roles', 'name')
                            ->multiple()
                            ->preload()
                            ->required(),
                        Select::make('work_shift')
                            ->label('الشيفت المسؤول عنه')
                            ->options(WorkShift::class)
                            ->placeholder('كل الشيفتات (غير مقيد بشيفت)')
                            ->helperText('عند التحديد تظهر لهذا الحساب في الصفحة الرئيسية إحصائيات الشيفت الخاص به فقط (حسابات owner ترى اليوم بالكامل).'),
                        Select::make('workstations')
                            ->label('الأجهزة المصرح له بها')
                            ->relationship('workstations', 'name')
                            ->multiple()
                            ->preload()
                            ->searchable()
                            ->helperText('اتركه فارغاً للسماح بكل الأجهزة والعيادات، أو اختر أجهزة محددة لتقييد الموظف بالعيادات المرتبطة بها. (حسابات owner مسموح لها دائمًا بكل الأجهزة والعيادات).')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('الاسم')->searchable(),
                TextColumn::make('email')->label('البريد الإلكتروني')->searchable(),
                TextColumn::make('roles.name')->label('الدور')->badge(),
                TextColumn::make('work_shift')->label('الشيفت')->badge()->color('warning')->placeholder('كل الشيفتات'),
                TextColumn::make('workstations.name')->label('الأجهزة')->badge()->color('info')->placeholder('كل الأجهزة'),
                TextColumn::make('created_at')->label('تاريخ الإنشاء')->date('Y-m-d'),
            ])
            ->recordActions([
                EditAction::make()->label('تعديل'),
                DeleteAction::make()->label('حذف'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
