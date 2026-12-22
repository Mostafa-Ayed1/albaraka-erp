<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentType;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Services\BookingService;
use App\Services\DentalLabService;
use App\Services\SlotService;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use App\Support\SlotFormatter;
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
use Illuminate\Support\HtmlString;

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
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $val = $state instanceof AppointmentType ? $state->value : $state;
                                $set('slot_time', $val === AppointmentType::Emergency->value ? now('Africa/Cairo')->format('H:i') : null);
                            })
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
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value], true))
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('doctor_id', null);
                                $set('slot_time', null);
                            }),

                        Select::make('doctor_id')
                            ->label(fn (Get $get): string => $this->typeValue($get) === AppointmentType::Emergency->value ? 'الطبيب (اختياري — لنسبة 50%)' : 'الطبيب')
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
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value, AppointmentType::Emergency->value], true))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value], true))
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state, Get $get): void {
                                if ($this->typeValue($get) !== AppointmentType::Emergency->value) {
                                    $set('slot_time', null);
                                }
                                if ($state && $this->typeValue($get) !== AppointmentType::Emergency->value) {
                                    $specId = Doctor::query()->whereKey($state)->value('specialty_id');
                                    if ($specId) {
                                        $set('specialty_id', $specId);
                                    }
                                }
                            }),

                        Select::make('emergency_price_egp')
                            ->label('إجمالي المبلغ من المريض (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: false))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->live(),

                        Select::make('supplies_cost_egp')
                            ->label('مبلغ المستلزمات المخصوم أولاً (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->live()
                            ->rules([
                                fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                    if ($this->typeValue($get) !== AppointmentType::Emergency->value) {
                                        return;
                                    }
                                    $total = Money::toPiasters($get('emergency_price_egp') ?? 0);
                                    $supplies = Money::toPiasters($value ?? 0);
                                    if ($supplies > $total) {
                                        $fail('مبلغ المستلزمات أكبر من إجمالي السعر.');
                                    }
                                },
                            ]),

                        TextInput::make('emergency_description')
                            ->label('وصف خدمة الطوارئ')
                            ->placeholder('غيار جرح / خياطة / محاليل / كشف طوارئ...')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->maxLength(255)
                            ->columnSpanFull(),

                        Placeholder::make('emergency_split_preview')
                            ->label('توزيع عيادة الطوارئ (بعد خصم المستلزمات أولاً)')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->content(function (Get $get): HtmlString {
                                $total = Money::toPiasters($get('emergency_price_egp') ?? 0);
                                $supplies = min($total, max(0, Money::toPiasters($get('supplies_cost_egp') ?? 0)));
                                $net = max(0, $total - $supplies);
                                $hasDoctor = filled($get('doctor_id'));
                                $docShare = $hasDoctor ? intdiv(($net * 50) + 50, 100) : 0;
                                $centerShare = $net - $docShare;

                                return new HtmlString(
                                    'الصافي: <strong>' . e(Money::format($net)) . '</strong> · '
                                    . 'نصيب الطبيب (50%): <strong>' . e(Money::format($docShare)) . '</strong> · '
                                    . 'نصيب المركز (50%): <strong>' . e(Money::format($centerShare)) . '</strong>'
                                );
                            })
                            ->columnSpanFull(),

                        Select::make('prosthetic_price_egp')
                            ->label('ثمن التركيبة للمريض (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: false))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->live(),

                        Select::make('dental_lab_id')
                            ->label('شركة التركيبات')
                            ->options(fn (): array => DentalLab::query()
                                ->where('is_active', true)
                                ->where('kind', PartnerKind::Prosthetic->value)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value && Money::toPiasters($get('prosthetic_cost_egp')) > 0),

                        Select::make('prosthetic_cost_egp')
                            ->label('تكلفة الشراء من شركة التركيبات (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->live(),

                        TextInput::make('prosthetic_description')
                            ->label('نوع / وصف التركيبة')
                            ->placeholder('طربوش زيركون / تركيبة بورسلين...')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->maxLength(255),

                        CheckboxList::make('service_ids')
                            ->label('الأشعة والتحاليل والباقات (اختياري إذا تم تحديد السعر)')
                            ->options(fn (): array => Service::query()
                                ->where('is_active', true)
                                ->get()
                                ->mapWithKeys(fn (Service $s): array => [
                                    $s->id => "{$s->name} (" . Money::format($s->price_piasters) . ')',
                                ])
                                ->all())
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->live()
                            ->columnSpanFull(),

                        Radio::make('lab_mode')
                            ->label('نوع الأشعة / المعمل (25% للدكتور / 75% للمركز)')
                            ->options([
                                'internal' => 'أشعة / معمل داخلي (25% للدكتور / 75% للمركز)',
                                'external' => 'أشعة / معمل خارجي (خصم التكلفة الخارجية أولاً ثم 25% / 75%)',
                            ])
                            ->default('internal')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->live()
                            ->columnSpanFull(),

                        Select::make('lab_price_egp')
                            ->label('ثمن الأشعة / التحليل للمريض (ج.م — إذا لم يُختر من القائمة أعلاه)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: false))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && empty($get('service_ids')))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && empty($get('service_ids')))
                            ->live(),

                        Select::make('lab_doctor_id')
                            ->label('الطبيب المحوِّل / المشارك (اختياري — لنسبة 25%)')
                            ->options(fn (): array => Doctor::query()->where('is_available', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)),

                        Select::make('external_lab_id')
                            ->label('مركز الأشعة / المعمل الخارجي')
                            ->options(fn (): array => DentalLab::query()
                                ->where('is_active', true)
                                ->where('kind', PartnerKind::ExternalLab->value)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && $get('lab_mode') === 'external')
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && $get('lab_mode') === 'external'
                                && Money::toPiasters($get('external_cost_egp')) > 0),

                        Select::make('external_cost_egp')
                            ->label('تكلفة الأشعة / التحليل من الجهة الخارجية (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && $get('lab_mode') === 'external')
                            ->live(),

                        TextInput::make('lab_description')
                            ->label('وصف الأشعة أو التحليل (اختياري)')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->maxLength(255)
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
                                $type = $this->typeValue($get);

                                if (in_array($type, [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value], true)) {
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

                                if ($type === AppointmentType::Emergency->value) {
                                    $times = [];
                                    $nowSlot = now('Africa/Cairo')->format('H:i');
                                    $times[$nowSlot] = SlotFormatter::toArabic12h($nowSlot) . ' (الآن)';
                                    for ($h = 0; $h < 24; $h++) {
                                        foreach (['00', '30'] as $m) {
                                            $val = sprintf('%02d:%s', $h, $m);
                                            $times[$val] ??= SlotFormatter::toArabic12h($val);
                                        }
                                    }

                                    return $times;
                                }

                                return [
                                    '09:00' => '09:00 ص',
                                    '12:00' => '12:00 م',
                                    '15:00' => '03:00 م',
                                    '18:00' => '06:00 م',
                                    '20:00' => '08:00 م',
                                ];
                            })
                            ->searchable()
                            ->disableOptionWhen(function (string $value, Get $get): bool {
                                if (! in_array($this->typeValue($get), [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value], true)) {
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
                        Select::make('amount_egp')
                            ->label('المبلغ المدفوع (ج.م)')
                            ->options(fn (Get $get): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $this->calculateTotalPiasters($get)))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->visible(fn (Get $get): bool => $get('payment_choice') === 'partial')
                            ->required(fn (Get $get): bool => $get('payment_choice') === 'partial'),
                        Select::make('method')
                            ->label('طريقة الدفع')
                            ->options(PaymentMethod::class)
                            ->default(PaymentMethod::Cash->value)
                            ->live()
                            ->helperText(function (Get $get): ?string {
                                $val = $get('method') instanceof PaymentMethod ? $get('method')->value : $get('method');
                                $transferPhone = Setting::getValue('payment_transfer_phone', '') ?: '01099979901';

                                return in_array($val, [PaymentMethod::Wallet->value, PaymentMethod::Instapay->value], true)
                                    ? "رقم المركز للتحويل (إنستاباي / فودافون كاش): {$transferPhone}"
                                    : null;
                            })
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

        if ($type === AppointmentType::Emergency) {
            $doctor = filled($data['doctor_id'] ?? null)
                ? Doctor::query()->find($data['doctor_id'])
                : null;

            return $bookingService->createEmergency(
                $doctor,
                $data['appointment_date'],
                $data['slot_time'],
                $data['patient_name'],
                $data['patient_phone'],
                Money::toPiasters($data['emergency_price_egp'] ?? 0),
                Money::toPiasters($data['supplies_cost_egp'] ?? 0),
                $data['emergency_description'] ?? null,
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                auth()->user(),
            );
        }

        if ($type === AppointmentType::Prosthetic) {
            $doctor = Doctor::query()->findOrFail($data['doctor_id']);
            $lab = filled($data['dental_lab_id'] ?? null)
                ? DentalLab::query()->find($data['dental_lab_id'])
                : null;

            return $bookingService->createProsthetic(
                $doctor,
                $data['appointment_date'],
                $data['slot_time'],
                $data['patient_name'],
                $data['patient_phone'],
                Money::toPiasters($data['prosthetic_price_egp'] ?? 0),
                $lab,
                Money::toPiasters($data['prosthetic_cost_egp'] ?? 0),
                $data['prosthetic_description'] ?? null,
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                auth()->user(),
            );
        }

        $payment['custom_lab_price_piasters'] = Money::toPiasters($data['lab_price_egp'] ?? 0);
        $payment['custom_lab_description'] = $data['lab_description'] ?? null;

        $appointment = $bookingService->createLab(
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

        $labMode = $data['lab_mode'] ?? 'internal';
        $externalLab = $labMode === 'external' && filled($data['external_lab_id'] ?? null)
            ? DentalLab::query()->find($data['external_lab_id'])
            : null;
        $referringDoctor = filled($data['lab_doctor_id'] ?? null)
            ? Doctor::query()->find($data['lab_doctor_id'])
            : null;

        return app(DentalLabService::class)->applyLabSettlement(
            $appointment,
            $appointment->total_piasters,
            $labMode,
            $externalLab,
            Money::toPiasters($data['external_cost_egp'] ?? 0),
            $data['lab_description'] ?? null,
            $referringDoctor,
            auth()->user(),
            0,
            0,
        );
    }

    protected function calculateTotalPiasters(Get $get): int
    {
        $type = $this->typeValue($get);

        if ($type === AppointmentType::Clinic->value) {
            $doctorId = $get('doctor_id');

            return $doctorId ? (int) (Doctor::query()->whereKey($doctorId)->value('fee_piasters') ?? 0) : 0;
        }

        if ($type === AppointmentType::Emergency->value) {
            return Money::toPiasters($get('emergency_price_egp') ?? 0);
        }

        if ($type === AppointmentType::Prosthetic->value) {
            return Money::toPiasters($get('prosthetic_price_egp') ?? 0);
        }

        $serviceIds = $get('service_ids') ?? [];
        $sum = empty($serviceIds)
            ? Money::toPiasters($get('lab_price_egp') ?? 0)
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
