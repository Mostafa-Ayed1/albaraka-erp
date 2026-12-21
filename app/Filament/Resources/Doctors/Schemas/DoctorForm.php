<?php

namespace App\Filament\Resources\Doctors\Schemas;

use App\Support\Money;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class DoctorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('بيانات الطبيب')
                    ->columns(2)
                    ->schema([
                        Select::make('specialty_id')
                            ->label('التخصص')
                            ->relationship('specialty', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('name')
                            ->label('اسم الطبيب')
                            ->required()
                            ->maxLength(120)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, ?string $state, ?string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                        TextInput::make('slug')
                            ->label('الرابط (Slug)')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(120),
                        TextInput::make('title')
                            ->label('الدرجة العلمية / المسمى')
                            ->required()
                            ->maxLength(160),
                        Select::make('fee_piasters')
                            ->label('سعر الكشف (ج.م)')
                            ->options(fn (? \App\Models\Doctor $record): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $record?->fee_piasters))
                            ->searchable()
                            ->optionsLimit(1000)
                            ->required()
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => Money::toPiasters($state)),
                        TextInput::make('commission_percent')
                            ->label('نسبة الطبيب (%) — اختياري')
                            ->numeric()
                            ->nullable()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('%'),
                        Toggle::make('is_available')
                            ->label('متاح للحجز')
                            ->default(true),
                        FileUpload::make('photo')
                            ->label('صورة الطبيب')
                            ->disk('public')
                            ->directory('doctors')
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatios([null, '4:3', '1:1', '3:4'])
                            ->imageResizeMode('contain')
                            ->imageResizeTargetWidth('800')
                            ->maxSize(2048)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->columnSpanFull(),
                        Textarea::make('bio')
                            ->label('نبذة عن الطبيب')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make('مواعيد العيادة الأسبوعية')
                    ->schema([
                        Repeater::make('schedules')
                            ->label('الفترات')
                            ->relationship('schedules')
                            ->columns(4)
                            ->schema([
                                Select::make('weekday')
                                    ->label('اليوم')
                                    ->options([
                                        0 => 'السبت',
                                        1 => 'الأحد',
                                        2 => 'الإثنين',
                                        3 => 'الثلاثاء',
                                        4 => 'الأربعاء',
                                        5 => 'الخميس',
                                        6 => 'الجمعة',
                                    ])
                                    ->required(),
                                TextInput::make('start_time')
                                    ->label('من (24 ساعة)')
                                    ->placeholder('17:00')
                                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                                    ->required(),
                                TextInput::make('end_time')
                                    ->label('إلى (24 ساعة)')
                                    ->placeholder('21:00')
                                    ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                                    ->required(),
                                TextInput::make('slot_minutes')
                                    ->label('مدة الكشف (دقيقة)')
                                    ->numeric()
                                    ->minValue(5)
                                    ->maxValue(120)
                                    ->default(30)
                                    ->required(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('إضافة فترة عمل'),
                    ]),
            ]);
    }
}
