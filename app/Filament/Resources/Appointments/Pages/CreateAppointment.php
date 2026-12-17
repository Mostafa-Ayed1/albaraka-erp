<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentType;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Services\BookingService;
use App\Services\SlotService;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class CreateAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    protected static ?string $title = 'حجز حضور مباشر (Walk-in)';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('نوع الحجز والموعد')
                    ->columns(2)
                    ->schema([
                        Radio::make('type')
                            ->label('نوع الحجز')
                            ->options(AppointmentType::class)
                            ->default(AppointmentType::Clinic->value)
                            ->required()
                            ->live()
                            ->columnSpanFull(),

                        Select::make('specialty_id')
                            ->label('التخصص (اختياري للتصفية)')
                            ->options(fn (): array => Specialty::query()
                                ->where('is_active', true)
                                ->whereHas('availableDoctors')
                                ->orderBy('sort_order')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Clinic->value)
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('doctor_id', null);
                                $set('slot_time', null);
                            }),

                        Select::make('doctor_id')
                            ->label('الطبيب')
                            ->options(function (Get $get): array {
                                $specialtyId = $get('specialty_id');

                                return Doctor::query()
                                    ->with('specialty')
                                    ->where('is_available', true)
                                    ->when($specialtyId, fn ($q) => $q->where('specialty_id', $specialtyId))
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (Doctor $doc): array => [
                                        $doc->id => $specialtyId
                                            ? "{$doc->name} (" . Money::format($doc->fee_piasters) . ')'
                                            : "{$doc->name} — {$doc->specialty?->name} (" . Money::format($doc->fee_piasters) . ')',
                                    ])
                                    ->all();
                            })
                            ->searchable()
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Clinic->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Clinic->value)
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                $set('slot_time', null);
                                if ($state) {
                                    $specId = Doctor::query()->whereKey($state)->value('specialty_id');
                                    if ($specId) {
                                        $set('specialty_id', $specId);
                                    }
                                }
                            }),

                        CheckboxList::make('service_ids')
                            ->label('التحاليل والباقات')
                            ->options(fn (): array => Service::query()
                                ->where('is_active', true)
                                ->get()
                                ->mapWithKeys(fn (Service $s): array => [
                                    $s->id => "{$s->name} (" . Money::format($s->price_piasters) . ')',
                                ])
                                ->all())
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->live()
                            ->columnSpanFull(),

                        DatePicker::make('appointment_date')
                            ->label('التاريخ')
                            ->default(now('Africa/Cairo')->toDateString())
                            ->minDate(now('Africa/Cairo')->toDateString())
                            ->maxDate(now('Africa/Cairo')->addDays(max(1, Setting::getInt('booking_max_days_ahead', 30)))->toDateString())
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('slot_time', null)),

                        Select::make('slot_time')
                            ->label('الموعد')
                            ->options(function (Get $get): array {
                                if ($this->typeValue($get) === AppointmentType::Clinic->value) {
                                    $doctorId = $get('doctor_id');
                                    $date = $get('appointment_date');
                                    if (! $doctorId || ! $date) {
                                        return [];
                                    }
                                    $doctor = Doctor::query()->find($doctorId);
                                    if (! $doctor) {
                                        return [];
                                    }

                                    return app(SlotService::class)
                                        ->availableSlots($doctor, $date)
                                        ->mapWithKeys(fn (array $slot): array => [
                                            $slot['value'] => $slot['label'] . ($slot['taken'] ? ' (محجوز)' : ''),
                                        ])
                                        ->all();
                                }

                                return [
                                    '09:00' => '09:00 ص',
                                    '12:00' => '12:00 م',
                                    '15:00' => '03:00 م',
                                    '18:00' => '06:00 م',
                                    '20:00' => '08:00 م',
                                ];
                            })
                            ->disableOptionWhen(function (string $value, Get $get): bool {
                                if ($this->typeValue($get) !== AppointmentType::Clinic->value) {
                                    return false;
                                }
                                $doctorId = $get('doctor_id');
                                $date = $get('appointment_date');
                                if (! $doctorId || ! $date) {
                                    return false;
                                }
                                $doctor = Doctor::query()->find($doctorId);
                                if (! $doctor) {
                                    return false;
                                }
                                $slot = app(SlotService::class)->availableSlots($doctor, $date)->firstWhere('value', $value);

                                return (bool) ($slot['taken'] ?? false);
                            })
                            ->required(),
                    ]),

                Section::make('بيانات المريض')
                    ->columns(2)
                    ->schema([
                        TextInput::make('patient_name')
                            ->label('اسم المريض')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('patient_phone')
                            ->label('رقم الموبايل')
                            ->required()
                            ->tel()
                            ->extraAttributes(['dir' => 'ltr'])
                            ->rules([
                                fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                                    if (! PhoneNormalizer::isValidEgyptianMobile(PhoneNormalizer::normalize((string) $value))) {
                                        $fail('رقم الموبايل غير صحيح.');
                                    }
                                },
                            ]),
                        TextInput::make('address')
                            ->label('العنوان (للسحب المنزلي)')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Home->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Home->value)
                            ->columnSpanFull(),
                        Textarea::make('notes')
                            ->label('ملاحظات')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                Section::make('الدفع')
                    ->columns(2)
                    ->schema([
                        Placeholder::make('calculated_total')
                            ->label('الإجمالي المحسوب')
                            ->content(fn (Get $get): string => Money::format($this->calculateTotalPiasters($get)))
                            ->columnSpanFull(),
                        Radio::make('payment_choice')
                            ->label('اختيار الدفع')
                            ->options([
                                'full' => 'دفع المبلغ بالكامل',
                                'partial' => 'دفع جزء من المبلغ',
                                'unpaid' => 'لم يدفع بعد',
                            ])
                            ->default('full')
                            ->required()
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('amount_egp')
                            ->label('المبلغ المدفوع (ج.م)')
                            ->numeric()
                            ->suffix('ج.م')
                            ->visible(fn (Get $get): bool => $get('payment_choice') === 'partial')
                            ->required(fn (Get $get): bool => $get('payment_choice') === 'partial'),
                        Select::make('method')
                            ->label('طريقة الدفع')
                            ->options(PaymentMethod::class)
                            ->default(PaymentMethod::Cash->value)
                            ->live()
                            ->visible(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true))
                            ->required(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)),
                        TextInput::make('reference')
                            ->label('رقم العملية / المرجع')
                            ->visible(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)
                                && filled($get('method'))
                                && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value))
                            ->required(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)
                                && filled($get('method'))
                                && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value)),
                        TextInput::make('payment_note')
                            ->label('ملاحظة الدفع')
                            ->visible(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)),
                    ]),
            ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        /** @var BookingService $bookingService */
        $bookingService = app(BookingService::class);
        $type = $data['type'] instanceof AppointmentType ? $data['type'] : AppointmentType::from($data['type']);

        $payment = [
            'choice' => $data['payment_choice'] ?? 'full',
            'amount_piasters' => isset($data['amount_egp']) ? Money::toPiasters($data['amount_egp']) : null,
            'method' => isset($data['method']) && $data['method'] !== null
                ? ($data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']))
                : null,
            'reference' => $data['reference'] ?? null,
            'note' => $data['payment_note'] ?? null,
        ];

        if ($type === AppointmentType::Clinic) {
            $doctor = Doctor::query()->findOrFail($data['doctor_id']);

            return $bookingService->createClinic(
                $doctor,
                $data['appointment_date'],
                $data['slot_time'],
                $data['patient_name'],
                $data['patient_phone'],
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                auth()->user(),
            );
        }

        return $bookingService->createLab(
            $type,
            $data['service_ids'] ?? [],
            $data['appointment_date'],
            $data['slot_time'],
            $data['patient_name'],
            $data['patient_phone'],
            $data['address'] ?? null,
            AppointmentSource::Walkin,
            $data['notes'] ?? null,
            $payment,
            auth()->user(),
        );
    }

    protected function calculateTotalPiasters(Get $get): int
    {
        $type = $this->typeValue($get);

        if ($type === AppointmentType::Clinic->value) {
            $doctorId = $get('doctor_id');

            return $doctorId ? (int) (Doctor::query()->whereKey($doctorId)->value('fee_piasters') ?? 0) : 0;
        }

        $serviceIds = $get('service_ids') ?? [];
        $sum = empty($serviceIds)
            ? 0
            : (int) Service::query()->whereIn('id', $serviceIds)->sum('price_piasters');

        if ($type === AppointmentType::Home->value) {
            $sum += max(0, Setting::getInt('home_visit_fee_piasters', 0));
        }

        return $sum;
    }

    protected function typeValue(Get $get): ?string
    {
        $type = $get('type');

        return $type instanceof AppointmentType ? $type->value : $type;
    }
}
