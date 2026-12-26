<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentType;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Services\BookingService;
use App\Services\CommissionCalculator;
use App\Services\DentalLabService;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class CreateAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    protected static ?string $title = 'الاستقبال — حجز سريع';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected static bool $canCreateAnother = false;

    protected ?Appointment $lastCreatedAppointment = null;

    /** @var array<string, array<int|string, string>> */
    protected array $serviceOptionsCache = [];

    /** @var array<int, int> */
    protected array $servicePriceCache = [];

    /** @var array<int, ?Specialty> */
    protected array $specialtyCache = [];

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()
            ->label('إضافة وطباعة')
            ->icon(Heroicon::OutlinedPrinter);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        if ($this->lastCreatedAppointment) {
            $queue = $this->lastCreatedAppointment->queue_number;
            $queueSuffix = $queue ? " — الدور رقم {$queue}" : '';

            return "تم الحجز ({$this->lastCreatedAppointment->booking_code}){$queueSuffix} — جاري الطباعة";
        }

        return 'تم الحجز وبدء طباعة الريسيت';
    }

    protected function afterCreate(): void
    {
        $this->lastCreatedAppointment = $this->record instanceof Appointment ? $this->record : null;
    }

    public function create(bool $another = false): void
    {
        $this->lastCreatedAppointment = null;

        parent::create(another: true);

        if ($this->lastCreatedAppointment !== null) {
            $this->dispatch(
                'brk-print-receipt',
                url: route('appointments.receipt', $this->lastCreatedAppointment) . '?embed=1&_t=' . hrtime(true),
            );
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('بيانات الحجز والمريض والدفع')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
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

                        DatePicker::make('appointment_date')
                            ->label('التاريخ')
                            ->default(now('Africa/Cairo')->toDateString())
                            ->minDate(now('Africa/Cairo')->toDateString())
                            ->maxDate(now('Africa/Cairo')->addDays(max(1, Setting::getInt('booking_max_days_ahead', 30)))->toDateString())
                            ->required(),

                        Select::make('specialty_id')
                            ->label('التخصص')
                            ->options(fn (): array => $this->allowedSpecialtyOptions())
                            ->searchable()
                            ->preload()
                            ->placeholder('اختر التخصص...')
                            ->required(fn (Get $get): bool => empty($get('doctor_id'))
                                && in_array($this->typeValue($get), [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value], true))
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                                $docId = $get('doctor_id');
                                if ($docId) {
                                    $docSpec = Doctor::query()->whereKey($docId)->value('specialty_id');
                                    if ((string) $docSpec !== (string) $state) {
                                        $set('doctor_id', null);
                                    }
                                }
                                $spec = $state ? $this->cachedSpecialty((int) $state) : null;
                                if (! $this->isDentistrySpecialty($spec)) {
                                    $set('has_prosthetic_lab', false);
                                }
                                if (! $this->isLabOrRadiologySpecialty($spec)) {
                                    $set('is_home_visit', false);
                                } else {
                                    $set('doctor_id', null);
                                }
                            }),

                        Toggle::make('has_prosthetic_lab')
                            ->label('مرتبط بشركة تركيبات؟')
                            ->default(false)
                            ->inline(false)
                            ->live()
                            ->visible(fn (Get $get): bool => $this->isDentistrySpecialty(
                                $this->resolvedSpecialtyFromIds($get('specialty_id'), $get('doctor_id'))
                            )),

                        Toggle::make('is_home_visit')
                            ->label('سحب / زيارة منزلية')
                            ->default(false)
                            ->inline(false)
                            ->live()
                            ->visible(fn (Get $get): bool => $this->isLabOrRadiologySpecialty(
                                $this->resolvedSpecialtyFromIds($get('specialty_id'), $get('doctor_id'))
                            )),

                        Select::make('doctor_id')
                            ->label(fn (Get $get): string => $this->typeValue($get) === AppointmentType::Emergency->value
                                ? 'الطبيب (اختياري — حسب نسبة التخصص)'
                                : 'الطبيب')
                            ->options(function (Get $get): array {
                                $specialtyId = $get('specialty_id');
                                $allowed = auth()->user()?->allowedSpecialtyIds();

                                return Doctor::query()
                                    ->with('specialty')
                                    ->where('is_available', true)
                                    ->when($allowed !== null, fn (Builder $q) => $q->whereIn('specialty_id', empty($allowed) ? [0] : $allowed))
                                    ->when($specialtyId, fn (Builder $q) => $q->where('specialty_id', $specialtyId))
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(function (Doctor $doc) use ($specialtyId): array {
                                        $label = $specialtyId
                                            ? $doc->name
                                            : "{$doc->name} — {$doc->specialty?->name}";

                                        if ($doc->fee_piasters > 0) {
                                            $label .= ' (' . Money::format($doc->fee_piasters) . ')';
                                        }

                                        return [$doc->id => $label];
                                    })
                                    ->all();
                            })
                            ->searchable()
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [
                                AppointmentType::Clinic->value,
                                AppointmentType::Prosthetic->value,
                                AppointmentType::Emergency->value,
                            ], true))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [
                                    AppointmentType::Clinic->value,
                                    AppointmentType::Prosthetic->value,
                                ], true) && $this->specialtyHasAvailableDoctors($get('specialty_id')))
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state, Get $get): void {
                                if ($state && $this->typeValue($get) !== AppointmentType::Emergency->value) {
                                    $specId = Doctor::query()->whereKey($state)->value('specialty_id');
                                    if ($specId) {
                                        $set('specialty_id', $specId);
                                    }
                                }
                            }),

                        Repeater::make('service_lines')
                            ->label('الخدمات (تظهر خدمات التخصص المختار + الخدمات العامة)')
                            ->columnSpanFull()
                            ->defaultItems(1)
                            ->minItems(0)
                            ->reorderable(false)
                            ->addActionLabel('إضافة خدمة أخرى')
                            ->columns(12)
                            ->live()
                            ->schema([
                                Select::make('service_id')
                                    ->label('الخدمة')
                                    ->options(fn (Get $get): array => $this->serviceOptions(
                                        $get('../../specialty_id') ? (int) $get('../../specialty_id') : null,
                                        $get('../../doctor_id') ? (int) $get('../../doctor_id') : null,
                                        $this->typeValueFromSpecialty(
                                            $get('../../specialty_id'),
                                            $get('../../doctor_id'),
                                            (bool) $get('../../has_prosthetic_lab'),
                                            (bool) $get('../../is_home_visit'),
                                        )->value,
                                    ))
                                    ->searchable()
                                    ->optionsLimit(2500)
                                    ->placeholder('اختر الخدمة...')
                                    ->live()
                                    ->columnSpan(['default' => 12, 'md' => 7]),

                                TextInput::make('quantity')
                                    ->label('الكمية')
                                    ->numeric()
                                    ->default(1)
                                    ->minValue(1)
                                    ->maxValue(99)
                                    ->required()
                                    ->live()
                                    ->columnSpan(['default' => 6, 'md' => 2]),

                                Placeholder::make('line_total')
                                    ->label('قيمة الخدمة')
                                    ->content(function (Get $get): HtmlString {
                                        $serviceId = $get('service_id');
                                        if (! $serviceId) {
                                            return new HtmlString('<span class="text-gray-400">—</span>');
                                        }
                                        $unit = $this->servicePricePiasters((int) $serviceId);
                                        $qty = max(1, (int) ($get('quantity') ?? 1));

                                        return new HtmlString(
                                            '<strong class="text-primary">' . e(Money::format($unit * $qty)) . '</strong>'
                                        );
                                    })
                                    ->columnSpan(['default' => 6, 'md' => 3]),
                            ]),

                        Select::make('nurse_id')
                            ->label('الممرضة (اختياري)')
                            ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value
                                && Money::toPiasters($get('nurse_fee_egp') ?? 0) > 0)
                            ->live(),

                        Select::make('nurse_fee_egp')
                            ->label('أجر الممرضة المخصوم أولاً (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value)
                            ->live(),

                        Placeholder::make('emergency_split_preview')
                            ->label('توزيع الطوارئ')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->content(function (Get $get): HtmlString {
                                $total = $this->calculateTotalPiasters($get);
                                $billedSupplies = $this->calculateSuppliesPiasters($get);
                                $docId = $get('doctor_id');
                                $doc = $docId ? Doctor::query()->with('specialty')->find($docId) : null;
                                $docPercent = $doc?->effectiveCommissionPercent();
                                $docFixed = $doc?->effectiveFixedFeePiasters();
                                $split = app(CommissionCalculator::class)->calculateEmergency(
                                    $total,
                                    0,
                                    0,
                                    $doc !== null,
                                    $docPercent,
                                    $docFixed,
                                    $billedSupplies,
                                );

                                $docLabel = $docFixed !== null
                                    ? 'الممارس (ثابت ' . Money::format($docFixed) . ')'
                                    : 'الطبيب (' . ($split['percent'] ?? 0) . '%)';

                                return new HtmlString(
                                    'الصافي: <strong>' . e(Money::format($split['net'])) . '</strong> · '
                                    . $docLabel . ': <strong>' . e(Money::format($split['doctor'])) . '</strong> · '
                                    . 'المركز: <strong>' . e(Money::format($split['center'])) . '</strong>'
                                );
                            })
                            ->columnSpan(['default' => 1, 'xl' => 2]),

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
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value && ! (bool) $get('explicit_zero_cost'))
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value
                                && ! (bool) $get('explicit_zero_cost')
                                && Money::toPiasters($get('prosthetic_cost_egp')) > 0),

                        Select::make('prosthetic_cost_egp')
                            ->label('تكلفة الشراء من شركة التركيبات (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value && ! (bool) $get('explicit_zero_cost'))
                            ->live()
                            ->rules([
                                fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                    if ($this->typeValue($get) !== AppointmentType::Prosthetic->value || (bool) $get('explicit_zero_cost')) {
                                        return;
                                    }
                                    if (Money::toPiasters($value ?? 0) <= 0) {
                                        $fail('حدد تكلفة شركة التركيبات أو فعّل خيار «بدون تكلفة شركة (صفر صريح)».');
                                    }
                                },
                            ]),

                        Toggle::make('explicit_zero_cost')
                            ->label('بدون تكلفة شركة (صفر صريح)')
                            ->default(false)
                            ->inline(false)
                            ->live()
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value),

                        TextInput::make('zero_cost_reason')
                            ->label('سبب تسجيل التكلفة صفر')
                            ->placeholder('مثال: تركيبة جاهزة بالعيادة / إجراء بدون معمل...')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value && (bool) $get('explicit_zero_cost'))
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Prosthetic->value && (bool) $get('explicit_zero_cost'))
                            ->maxLength(255),

                        Radio::make('lab_mode')
                            ->label('نوع الأشعة / المعمل (25% للدكتور / 75% للمركز)')
                            ->options([
                                'internal' => 'أشعة / معمل داخلي (25% للدكتور / 75% للمركز)',
                                'external' => 'أشعة / معمل خارجي (خصم التكلفة الخارجية أولاً ثم 25% / 75%)',
                            ])
                            ->inline()
                            ->default('internal')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->live()
                            ->columnSpanFull(),

                        Select::make('lab_doctor_id')
                            ->label('الطبيب المحوِّل / المشارك (25%)')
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
                            ->label('تكلفة الجهة الخارجية (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && $get('lab_mode') === 'external')
                            ->live(),

                        TextInput::make('address')
                            ->label('العنوان (للسحب المنزلي)')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Home->value)
                            ->required(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Home->value)
                            ->columnSpan(['default' => 1, 'xl' => 2]),

                        TextInput::make('notes')
                            ->label('ملاحظات (اختياري)')
                            ->maxLength(255),

                        Placeholder::make('calculated_total')
                            ->label('الإجمالي المطلوب')
                            ->content(fn (Get $get): HtmlString => new HtmlString(
                                '<span class="text-lg font-extrabold text-primary">' . e(Money::format($this->calculateTotalPiasters($get))) . '</span>'
                            )),

                        Radio::make('payment_choice')
                            ->label('حالة الدفع')
                            ->options([
                                'full' => 'دفع المبلغ بالكامل',
                                'partial' => 'دفع جزء من المبلغ',
                                'unpaid' => 'لم يدفع بعد',
                            ])
                            ->inline()
                            ->default('full')
                            ->required()
                            ->live()
                            ->columnSpan(['default' => 1, 'md' => 2, 'xl' => 2]),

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
        $staff = auth()->user();
        $serviceLines = $this->normalizeSubmittedServiceLines($data['service_lines'] ?? []);
        $specialty = $this->resolvedSpecialtyFromIds($data['specialty_id'] ?? null, $data['doctor_id'] ?? null);
        $type = $this->typeValueFromSpecialty(
            $data['specialty_id'] ?? null,
            $data['doctor_id'] ?? null,
            (bool) ($data['has_prosthetic_lab'] ?? false),
            (bool) ($data['is_home_visit'] ?? false),
        );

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
            $doctor = filled($data['doctor_id'] ?? null)
                ? Doctor::query()->findOrFail($data['doctor_id'])
                : null;
            if ($staff && $doctor && ! $staff->canAccessDoctor($doctor)) {
                throw new AuthorizationException('هذا الجهاز غير مصرح له بالحجز في هذه العيادة.');
            }
            if ($serviceLines === [] && (! $doctor || $doctor->fee_piasters <= 0)) {
                throw ValidationException::withMessages([
                    'data.service_lines' => 'اختر خدمة واحدة على الأقل لإتمام الحجز.',
                ]);
            }

            return $bookingService->createClinic(
                $doctor,
                $data['appointment_date'],
                null,
                $data['patient_name'],
                $data['patient_phone'],
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                $staff,
                null,
                null,
                $serviceLines,
                $specialty,
            );
        }

        if ($type === AppointmentType::Emergency) {
            if ($staff && ! $staff->canBookEmergencyOnWorkstations()) {
                throw new AuthorizationException('هذا الجهاز غير مصرح له بحجز الطوارئ.');
            }
            $doctor = filled($data['doctor_id'] ?? null)
                ? Doctor::query()->find($data['doctor_id'])
                : null;
            if ($staff && $doctor && ! $staff->canAccessDoctor($doctor)) {
                throw new AuthorizationException('هذا الجهاز غير مصرح له بالحجز لهذا الطبيب.');
            }
            if ($serviceLines === []) {
                throw ValidationException::withMessages([
                    'data.service_lines' => 'اختر خدمة طوارئ واحدة على الأقل.',
                ]);
            }

            return $bookingService->createEmergency(
                $doctor,
                $data['appointment_date'],
                null,
                $data['patient_name'],
                $data['patient_phone'],
                0,
                0,
                null,
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                $staff,
                null,
                null,
                null,
                0,
                $serviceLines,
            );
        }

        if ($type === AppointmentType::Prosthetic) {
            $doctor = Doctor::query()->findOrFail($data['doctor_id']);
            if ($staff && ! $staff->canAccessDoctor($doctor)) {
                throw new AuthorizationException('هذا الجهاز غير مصرح له بالحجز في هذه العيادة.');
            }
            if ($serviceLines === []) {
                throw ValidationException::withMessages([
                    'data.service_lines' => 'اختر خدمة واحدة على الأقل للتركيبة.',
                ]);
            }
            $explicitZeroCost = (bool) ($data['explicit_zero_cost'] ?? false);
            $lab = ! $explicitZeroCost && filled($data['dental_lab_id'] ?? null)
                ? DentalLab::query()->find($data['dental_lab_id'])
                : null;
            $nurse = filled($data['nurse_id'] ?? null)
                ? Employee::query()->find($data['nurse_id'])
                : null;

            return $bookingService->createProsthetic(
                $doctor,
                $data['appointment_date'],
                null,
                $data['patient_name'],
                $data['patient_phone'],
                0,
                $lab,
                $explicitZeroCost ? 0 : Money::toPiasters($data['prosthetic_cost_egp'] ?? 0),
                null,
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                $staff,
                null,
                null,
                $explicitZeroCost,
                $data['zero_cost_reason'] ?? null,
                $nurse,
                Money::toPiasters($data['nurse_fee_egp'] ?? 0),
                $serviceLines,
            );
        }

        if ($staff && ! $staff->canBookLabOnWorkstations()) {
            throw new AuthorizationException('هذا الجهاز غير مصرح له بحجز الأشعة والتحاليل.');
        }

        if ($serviceLines === []) {
            throw ValidationException::withMessages([
                'data.service_lines' => 'اختر خدمة واحدة على الأقل.',
            ]);
        }

        $appointment = $bookingService->createLab(
            $type,
            [],
            $data['appointment_date'],
            null,
            $data['patient_name'],
            $data['patient_phone'],
            $data['address'] ?? null,
            AppointmentSource::Walkin,
            $data['notes'] ?? null,
            $payment,
            auth()->user(),
            null,
            null,
            $serviceLines,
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
            null,
            $referringDoctor,
            auth()->user(),
            0,
            0,
        );
    }

    /**
     * @return array<int, string>
     */
    protected function allowedSpecialtyOptions(): array
    {
        $user = auth()->user();
        $allowed = $user?->allowedSpecialtyIds();

        return Specialty::query()
            ->where('is_active', true)
            ->when($allowed !== null, function (Builder $q) use ($allowed, $user): void {
                $ids = $allowed;
                if ($user?->canBookEmergencyOnWorkstations()) {
                    $emergencyId = Specialty::query()
                        ->where('slug', 'emergency')
                        ->orWhere('name', 'الطوارئ')
                        ->value('id');
                    if ($emergencyId) {
                        $ids[] = (int) $emergencyId;
                    }
                }
                if ($user?->canBookLabOnWorkstations()) {
                    $labIds = Specialty::query()
                        ->whereIn('slug', ['maaml', 'ashaa'])
                        ->orWhereIn('name', ['معمل', 'أشعة'])
                        ->pluck('id')
                        ->map(fn ($id): int => (int) $id)
                        ->all();
                    $ids = array_merge($ids, $labIds);
                }
                $ids = array_values(array_unique($ids));
                $q->whereIn('id', empty($ids) ? [0] : $ids);
            })
            ->orderBy('sort_order')
            ->pluck('name', 'id')
            ->all();
    }

    protected function specialtyHasAvailableDoctors(mixed $specialtyId): bool
    {
        if (! $specialtyId) {
            return true;
        }

        return Doctor::query()
            ->where('specialty_id', (int) $specialtyId)
            ->where('is_available', true)
            ->exists();
    }

    /**
     * @return array<int, string>
     */
    protected function serviceOptions(?int $specialtyId, ?int $doctorId = null, ?string $type = null): array
    {
        $effectiveSpecialtyId = $specialtyId;
        if ($effectiveSpecialtyId === null && $doctorId !== null) {
            $effectiveSpecialtyId = (int) (Doctor::query()->whereKey($doctorId)->value('specialty_id') ?? 0) ?: null;
        }

        $isLabMode = in_array($type, [AppointmentType::Lab->value, AppointmentType::Home->value], true);
        $cacheKey = ($effectiveSpecialtyId ?? 'all') . ':' . ($isLabMode ? 'lab' : 'std');
        if (isset($this->serviceOptionsCache[$cacheKey])) {
            return $this->serviceOptionsCache[$cacheKey];
        }

        $services = Service::query()
            ->with('specialty:id,name,slug')
            ->forSpecialty($effectiveSpecialtyId)
            ->when(
                $effectiveSpecialtyId === null && $isLabMode,
                fn (Builder $q) => $q->where(fn (Builder $sub) => $sub->where('is_general', false)->orWhere('is_supplies', true)),
            )
            ->orderByRaw('CASE WHEN is_supplies = 1 THEN 1 ELSE 0 END ASC')
            ->orderByRaw("CASE WHEN code LIKE 'er-%' OR code LIKE 'LAB-%' OR code LIKE 'SUR-%' OR code LIKE 'home-%' THEN 1 ELSE 0 END ASC")
            ->when($effectiveSpecialtyId !== null, fn (Builder $q) => $q->orderByRaw('CASE WHEN specialty_id = ? THEN 0 ELSE 1 END ASC', [$effectiveSpecialtyId]))
            ->orderBy('name')
            ->orderBy('price_piasters')
            ->get(['id', 'code', 'specialty_id', 'name', 'price_piasters', 'is_general', 'is_supplies']);

        $options = [];
        foreach ($services as $s) {
            $this->servicePriceCache[$s->id] = (int) $s->price_piasters;

            $isSupplies = (bool) $s->is_supplies;
            $isGeneral = (bool) $s->is_general
                || $s->specialty?->slug === 'khdmat-aaam'
                || $s->specialty?->name === 'خدمات عامة';

            $label = "{$s->name} — " . Money::format($s->price_piasters);
            if ($isSupplies && $s->specialty_id !== $effectiveSpecialtyId) {
                $label .= ' (مستلزمات)';
            } elseif ($effectiveSpecialtyId !== null && $isGeneral && $s->specialty_id !== $effectiveSpecialtyId) {
                $label .= ' (خدمات عامة)';
            } elseif ($effectiveSpecialtyId === null && $s->specialty) {
                $label .= " ({$s->specialty->name})";
            }
            if (filled($s->code)) {
                $label .= " [{$s->code}]";
            }

            $options[$s->id] = $label;
        }

        return $this->serviceOptionsCache[$cacheKey] = $options;
    }

    protected function calculateSuppliesPiasters(Get $get): int
    {
        $rawLines = $get('service_lines') ?? [];
        if (! is_array($rawLines)) {
            return 0;
        }

        $serviceIds = collect($rawLines)
            ->pluck('service_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($serviceIds === []) {
            return 0;
        }

        $suppliesIds = Service::query()
            ->whereIn('id', $serviceIds)
            ->where('is_supplies', true)
            ->pluck('id')
            ->flip();

        $sum = 0;
        foreach ($rawLines as $row) {
            if (! is_array($row) || blank($row['service_id'] ?? null)) {
                continue;
            }
            $sid = (int) $row['service_id'];
            if ($suppliesIds->has($sid)) {
                $qty = max(1, (int) ($row['quantity'] ?? 1));
                $sum += $this->servicePricePiasters($sid) * $qty;
            }
        }

        return $sum;
    }

    protected function servicePricePiasters(int $serviceId): int
    {
        if (isset($this->servicePriceCache[$serviceId])) {
            return $this->servicePriceCache[$serviceId];
        }

        $price = (int) (Service::query()->whereKey($serviceId)->value('price_piasters') ?? 0);

        return $this->servicePriceCache[$serviceId] = $price;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawLines
     * @return array<int, array{service_id: int, quantity: int}>
     */
    protected function normalizeSubmittedServiceLines(array $rawLines): array
    {
        $lines = [];
        foreach ($rawLines as $row) {
            if (! is_array($row) || blank($row['service_id'] ?? null)) {
                continue;
            }
            $lines[] = [
                'service_id' => (int) $row['service_id'],
                'quantity' => max(1, min(99, (int) ($row['quantity'] ?? 1))),
            ];
        }

        return $lines;
    }

    protected function calculateTotalPiasters(Get $get): int
    {
        $type = $this->typeValue($get);
        $rawLines = $get('service_lines') ?? [];
        $sum = 0;

        if (is_array($rawLines)) {
            foreach ($rawLines as $row) {
                if (! is_array($row) || blank($row['service_id'] ?? null)) {
                    continue;
                }
                $qty = max(1, (int) ($row['quantity'] ?? 1));
                $sum += $this->servicePricePiasters((int) $row['service_id']) * $qty;
            }
        }

        if ($sum === 0 && $type === AppointmentType::Clinic->value) {
            $doctorId = $get('doctor_id');
            if ($doctorId) {
                $sum = (int) (Doctor::query()->whereKey($doctorId)->value('fee_piasters') ?? 0);
            }
        }

        if ($type === AppointmentType::Home->value) {
            $sum += max(0, Setting::getInt('home_visit_fee_piasters', 0));
        }

        return $sum;
    }

    protected function cachedSpecialty(?int $id): ?Specialty
    {
        if (! $id) {
            return null;
        }

        if (array_key_exists($id, $this->specialtyCache)) {
            return $this->specialtyCache[$id];
        }

        return $this->specialtyCache[$id] = Specialty::query()->find($id, ['id', 'name', 'slug']);
    }

    protected function resolvedSpecialtyFromIds(mixed $specialtyId, mixed $doctorId): ?Specialty
    {
        if (filled($specialtyId)) {
            return $this->cachedSpecialty((int) $specialtyId);
        }

        if (filled($doctorId)) {
            $docSpecId = Doctor::query()->whereKey((int) $doctorId)->value('specialty_id');

            return $docSpecId ? $this->cachedSpecialty((int) $docSpecId) : null;
        }

        return null;
    }

    protected function isEmergencySpecialty(?Specialty $specialty): bool
    {
        return $specialty !== null && ($specialty->slug === 'emergency' || str_contains($specialty->name, 'طوارئ'));
    }

    protected function isLabOrRadiologySpecialty(?Specialty $specialty): bool
    {
        return $specialty !== null && (
            in_array($specialty->slug, ['maaml', 'ashaa', 'lab', 'radiology'], true)
            || str_contains($specialty->name, 'معمل')
            || str_contains($specialty->name, 'تحاليل')
            || str_contains($specialty->name, 'أشعة')
            || str_contains($specialty->name, 'اشعة')
        );
    }

    protected function isDentistrySpecialty(?Specialty $specialty): bool
    {
        return $specialty !== null && (
            $specialty->slug === 'dentistry'
            || str_contains($specialty->name, 'أسنان')
            || str_contains($specialty->name, 'اسنان')
        );
    }

    protected function typeValueFromSpecialty(
        mixed $specialtyId,
        mixed $doctorId,
        bool $hasProstheticLab = false,
        bool $isHomeVisit = false,
    ): AppointmentType {
        $specialty = $this->resolvedSpecialtyFromIds($specialtyId, $doctorId);

        if ($this->isEmergencySpecialty($specialty)) {
            return AppointmentType::Emergency;
        }

        if ($this->isLabOrRadiologySpecialty($specialty)) {
            return $isHomeVisit ? AppointmentType::Home : AppointmentType::Lab;
        }

        if ($hasProstheticLab) {
            return AppointmentType::Prosthetic;
        }

        return AppointmentType::Clinic;
    }

    protected function typeValue(Get $get): ?string
    {
        return $this->typeValueFromSpecialty(
            $get('specialty_id'),
            $get('doctor_id'),
            (bool) $get('has_prosthetic_lab'),
            (bool) $get('is_home_visit'),
        )->value;
    }
}
