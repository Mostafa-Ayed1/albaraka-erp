<?php

namespace App\Filament\Resources\Doctors\Schemas;

use App\Models\Doctor;
use App\Models\Specialty;
use App\Support\Money;
use App\Support\SlotFormatter;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, mixed $state, ?Doctor $record): void {
                                if (self::isEmergencySpecialty($state)) {
                                    $set('fee_piasters', '0');
                                } elseif ($get('fee_piasters') === '0') {
                                    $set('fee_piasters', null);
                                }

                                if ($record === null && filled($state) && blank($get('commission_percent'))) {
                                    $defaultPct = Specialty::query()->whereKey((int) $state)->value('default_commission_percent');
                                    if ($defaultPct !== null) {
                                        $set('commission_percent', (string) $defaultPct);
                                    }
                                }
                            })
                            ->required(),
                        TextInput::make('name')
                            ->label('اسم الطبيب')
                            ->required()
                            ->maxLength(120)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, ?string $state, ?string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                        TextInput::make('slug')
                            ->label('الرابط (Slug) — اختياري')
                            ->placeholder('يُنشأ تلقائياً إذا تُرك فارغاً')
                            ->nullable()
                            ->unique(ignoreRecord: true)
                            ->maxLength(120),
                        TextInput::make('title')
                            ->label('الدرجة العلمية / المسمى (اختياري)')
                            ->nullable()
                            ->maxLength(160),
                        Select::make('fee_piasters')
                            ->label('سعر الكشف (ج.م)')
                            ->options(fn (Get $get, ?Doctor $record): array => Money::egpSelectOptions(
                                allowZero: self::isEmergencySpecialty($get('specialty_id')),
                                extraPiasters: $record?->fee_piasters,
                            ))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->required(fn (Get $get): bool => ! self::isEmergencySpecialty($get('specialty_id')))
                            ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                            ->dehydrateStateUsing(fn (mixed $state): int => filled($state) ? Money::toPiasters($state) : 0),
                        TextInput::make('commission_percent')
                            ->label('نسبة الطبيب (%)')
                            ->numeric()
                            ->required()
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
                                Select::make('start_time')
                                    ->label('من الساعة')
                                    ->options(fn (?string $state): array => SlotFormatter::scheduleTimeOptions(extraTime: $state))
                                    ->searchable()
                                    ->default('17:00')
                                    ->required(),
                                Select::make('end_time')
                                    ->label('إلى الساعة')
                                    ->options(fn (?string $state): array => SlotFormatter::scheduleTimeOptions(extraTime: $state))
                                    ->searchable()
                                    ->default('21:00')
                                    ->rules([
                                        fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                            $start = $get('start_time');
                                            if (is_string($start) && is_string($value) && $value <= $start) {
                                                $fail('وقت النهاية يجب أن يكون بعد وقت البداية.');
                                            }
                                        },
                                    ])
                                    ->required(),
                                TextInput::make('slot_minutes')
                                    ->label('مدة الكشف (دقيقة)')
                                    ->numeric()
                                    ->minValue(5)
                                    ->maxValue(120)
                                    ->default(5)
                                    ->required(),
                            ])
                            ->defaultItems(0)
                            ->addActionLabel('إضافة فترة عمل'),
                    ]),
            ]);
    }

    protected static function isEmergencySpecialty(mixed $specialtyId): bool
    {
        if (blank($specialtyId)) {
            return false;
        }

        $specialty = Specialty::query()->find((int) $specialtyId);

        return $specialty !== null && (
            $specialty->slug === 'emergency'
            || str_contains($specialty->name, 'طوارئ')
        );
    }
}
