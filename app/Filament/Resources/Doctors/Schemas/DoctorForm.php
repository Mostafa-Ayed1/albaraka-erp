<?php

namespace App\Filament\Resources\Doctors\Schemas;

use App\Models\Doctor;
use App\Models\Specialty;
use App\Support\Money;
use App\Support\SlotFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Fieldset;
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
            ->columns(1)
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
                    ->description('الجدول جاهز بكل أيام الأسبوع افتراضياً. عدّل أي يوم مباشرة من الجدول أو استخدم التعيين السريع لتطبيق موعد واحد على عدة أيام.')
                    ->columnSpanFull()
                    ->headerActions([
                        Action::make('fillAllWeekdays')
                            ->label('كل الأسبوع (9 ص – 11 م)')
                            ->color('gray')
                            ->size('sm')
                            ->action(function (Get $get, Set $set): void {
                                $items = is_array($get('schedules')) ? $get('schedules') : [];
                                $presentDays = collect($items)
                                    ->pluck('weekday')
                                    ->filter(fn ($v): bool => $v !== null && $v !== '')
                                    ->map(fn ($v): int => (int) $v)
                                    ->all();

                                foreach (self::allWeekdaysScheduleDefaults() as $defaultRow) {
                                    if (! in_array($defaultRow['weekday'], $presentDays, true)) {
                                        $items[(string) Str::uuid()] = $defaultRow;
                                    }
                                }

                                $set('schedules', $items);
                            }),
                        Action::make('clearAllSchedules')
                            ->label('مسح الكل')
                            ->color('danger')
                            ->size('sm')
                            ->action(fn (Set $set) => $set('schedules', [])),
                    ])
                    ->schema([
                        Fieldset::make('تعيين سريع لعدة أيام بضغطة واحدة')
                            ->columns(4)
                            ->schema([
                                CheckboxList::make('quick_days')
                                    ->label('اختر الأيام')
                                    ->options(self::weekdayOptions())
                                    ->columns(['default' => 2, 'sm' => 4, 'lg' => 7])
                                    ->bulkToggleable()
                                    ->selectAllAction(fn (Action $action) => $action->label('تحديد الكل'))
                                    ->deselectAllAction(fn (Action $action) => $action->label('إلغاء الكل'))
                                    ->default(range(0, 6))
                                    ->dehydrated(false)
                                    ->columnSpanFull(),
                                Select::make('quick_start_time')
                                    ->label('من الساعة')
                                    ->options(fn (?string $state): array => SlotFormatter::scheduleTimeOptions(extraTime: $state))
                                    ->searchable()
                                    ->default('17:00')
                                    ->dehydrated(false),
                                Select::make('quick_end_time')
                                    ->label('إلى الساعة')
                                    ->options(fn (?string $state): array => SlotFormatter::scheduleTimeOptions(extraTime: $state))
                                    ->searchable()
                                    ->default('21:00')
                                    ->dehydrated(false),
                                TextInput::make('quick_slot_minutes')
                                    ->label('مدة الكشف (دقيقة)')
                                    ->numeric()
                                    ->minValue(5)
                                    ->maxValue(120)
                                    ->default(5)
                                    ->dehydrated(false),
                                Actions::make([
                                    Action::make('applyQuickSchedule')
                                        ->label('تطبيق على الأيام المحددة')
                                        ->color('primary')
                                        ->action(function (Get $get, Set $set): void {
                                            $days = collect($get('quick_days') ?? [])
                                                ->filter(fn ($v): bool => $v !== null && $v !== '')
                                                ->map(fn ($v): int => (int) $v)
                                                ->unique()
                                                ->sort()
                                                ->values()
                                                ->all();

                                            $start = (string) ($get('quick_start_time') ?: '17:00');
                                            $end = (string) ($get('quick_end_time') ?: '21:00');
                                            $minutes = max(5, min(120, (int) ($get('quick_slot_minutes') ?: 5)));

                                            if (empty($days)) {
                                                Notification::make()
                                                    ->title('اختر يوماً واحداً على الأقل للتطبيق')
                                                    ->warning()
                                                    ->send();

                                                return;
                                            }

                                            if ($end <= $start) {
                                                Notification::make()
                                                    ->title('وقت النهاية يجب أن يكون بعد وقت البداية')
                                                    ->danger()
                                                    ->send();

                                                return;
                                            }

                                            $items = is_array($get('schedules')) ? $get('schedules') : [];
                                            $existingKeysByDay = [];

                                            foreach ($items as $key => $row) {
                                                if (isset($row['weekday']) && $row['weekday'] !== '' && $row['weekday'] !== null) {
                                                    $d = (int) $row['weekday'];
                                                    if (in_array($d, $days, true)) {
                                                        if (! isset($existingKeysByDay[$d])) {
                                                            $existingKeysByDay[$d] = $key;
                                                        } else {
                                                            unset($items[$key]);
                                                        }
                                                    }
                                                }
                                            }

                                            foreach ($days as $day) {
                                                $targetKey = $existingKeysByDay[$day] ?? (string) Str::uuid();
                                                $items[$targetKey] = [
                                                    'weekday' => $day,
                                                    'start_time' => $start,
                                                    'end_time' => $end,
                                                    'slot_minutes' => $minutes,
                                                ];
                                            }

                                            uasort($items, fn (array $a, array $b): int => ((int) ($a['weekday'] ?? 99)) <=> ((int) ($b['weekday'] ?? 99)));
                                            $set('schedules', $items);

                                            Notification::make()
                                                ->title('تم تحديث مواعيد الأيام المحددة')
                                                ->success()
                                                ->send();
                                        }),
                                ])->key('quick_schedule_actions')->verticallyAlignEnd(),
                            ]),

                        Repeater::make('schedules')
                            ->label('جدول المواعيد الأسبوعي')
                            ->relationship('schedules')
                            ->table([
                                TableColumn::make('اليوم')->markAsRequired(),
                                TableColumn::make('من الساعة')->markAsRequired(),
                                TableColumn::make('إلى الساعة')->markAsRequired(),
                                TableColumn::make('مدة الكشف (دقيقة)')->width('135px')->markAsRequired(),
                            ])
                            ->compact()
                            ->reorderable(false)
                            ->schema([
                                Select::make('weekday')
                                    ->label('اليوم')
                                    ->options(self::weekdayOptions())
                                    ->required(),
                                Select::make('start_time')
                                    ->label('من الساعة')
                                    ->options(fn (?string $state): array => SlotFormatter::scheduleTimeOptions(extraTime: $state))
                                    ->searchable()
                                    ->default('09:00')
                                    ->required(),
                                Select::make('end_time')
                                    ->label('إلى الساعة')
                                    ->options(fn (?string $state): array => SlotFormatter::scheduleTimeOptions(extraTime: $state))
                                    ->searchable()
                                    ->default('23:00')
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
                            ->default(fn (?Doctor $record): array => $record === null ? self::allWeekdaysScheduleDefaults() : [])
                            ->addActionLabel('إضافة فترة عمل إضافية'),
                    ]),
            ]);
    }

    /**
     * @return array<int, string>
     */
    protected static function weekdayOptions(): array
    {
        return [
            0 => 'السبت',
            1 => 'الأحد',
            2 => 'الإثنين',
            3 => 'الثلاثاء',
            4 => 'الأربعاء',
            5 => 'الخميس',
            6 => 'الجمعة',
        ];
    }

    /**
     * @return array<int, array{weekday: int, start_time: string, end_time: string, slot_minutes: int}>
     */
    protected static function allWeekdaysScheduleDefaults(): array
    {
        return array_map(fn (int $day): array => [
            'weekday' => $day,
            'start_time' => '09:00',
            'end_time' => '23:00',
            'slot_minutes' => 5,
        ], range(0, 6));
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
