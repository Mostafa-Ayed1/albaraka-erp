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
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

class CreateAppointment extends CreateRecord
{
    protected static string $resource = AppointmentResource::class;

    protected static ?string $title = 'الاستقبال — حجز سريع';

    protected Width|string|null $maxContentWidth = Width::Full;

    protected static bool $canCreateAnother = false;

    protected ?Appointment $lastCreatedAppointment = null;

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
                        Radio::make('type')
                            ->label('نوع الحجز')
                            ->options(fn (): array => $this->allowedTypeOptions())
                            ->default(fn (): string => (string) (array_key_first($this->allowedTypeOptions()) ?? AppointmentType::Clinic->value))
                            ->inline()
                            ->required()
                            ->live()
                            ->columnSpanFull(),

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

                        Select::make('specialty_id')
                            ->label('التخصص (اختياري للتصفية)')
                            ->options(function (): array {
                                $allowed = auth()->user()?->allowedSpecialtyIds();

                                return Specialty::query()
                                    ->where('is_active', true)
                                    ->whereHas('availableDoctors')
                                    ->when($allowed !== null, fn ($q) => $q->whereIn('id', empty($allowed) ? [0] : $allowed))
                                    ->orderBy('sort_order')
                                    ->pluck('name', 'id')
                                    ->all();
                            })
                            ->searchable()
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value], true))
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('doctor_id', null)),

                        Select::make('doctor_id')
                            ->label(fn (Get $get): string => $this->typeValue($get) === AppointmentType::Emergency->value ? 'الطبيب (اختياري — 50%)' : 'الطبيب')
                            ->options(function (Get $get): array {
                                $specialtyId = $get('specialty_id');
                                $allowed = auth()->user()?->allowedSpecialtyIds();

                                return Doctor::query()
                                    ->with('specialty')
                                    ->where('is_available', true)
                                    ->when($allowed !== null, fn ($q) => $q->whereIn('specialty_id', empty($allowed) ? [0] : $allowed))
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
                                if ($state && $this->typeValue($get) !== AppointmentType::Emergency->value) {
                                    $specId = Doctor::query()->whereKey($state)->value('specialty_id');
                                    if ($specId) {
                                        $set('specialty_id', $specId);
                                    }
                                }
                            }),

                        DatePicker::make('appointment_date')
                            ->label('التاريخ')
                            ->default(now('Africa/Cairo')->toDateString())
                            ->minDate(now('Africa/Cairo')->toDateString())
                            ->maxDate(now('Africa/Cairo')->addDays(max(1, Setting::getInt('booking_max_days_ahead', 30)))->toDateString())
                            ->required(),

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
                            ->maxLength(255),

                        Select::make('nurse_id')
                            ->label('الممرضة (اختياري)')
                            ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Emergency->value, AppointmentType::Prosthetic->value], true))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Emergency->value, AppointmentType::Prosthetic->value], true)
                                && Money::toPiasters($get('nurse_fee_egp') ?? 0) > 0)
                            ->live(),

                        Select::make('nurse_fee_egp')
                            ->label('أجر الممرضة المخصوم أولاً (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: true))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->default('0')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Emergency->value, AppointmentType::Prosthetic->value], true))
                            ->live(),

                        Placeholder::make('emergency_split_preview')
                            ->label('توزيع عيادة الطوارئ (بعد خصم المستلزمات وأجر الممرضة)')
                            ->visible(fn (Get $get): bool => $this->typeValue($get) === AppointmentType::Emergency->value)
                            ->content(function (Get $get): HtmlString {
                                $total = Money::toPiasters($get('emergency_price_egp') ?? 0);
                                $supplies = min($total, max(0, Money::toPiasters($get('supplies_cost_egp') ?? 0)));
                                $nurseFee = min(max(0, $total - $supplies), max(0, Money::toPiasters($get('nurse_fee_egp') ?? 0)));
                                $split = app(CommissionCalculator::class)->calculateEmergency(
                                    $total,
                                    $supplies,
                                    $nurseFee,
                                    filled($get('doctor_id')),
                                );

                                return new HtmlString(
                                    'الصافي: <strong>' . e(Money::format($split['net'])) . '</strong> · '
                                    . 'الطبيب (50%): <strong>' . e(Money::format($split['doctor'])) . '</strong> · '
                                    . 'المركز (50%): <strong>' . e(Money::format($split['center'])) . '</strong>'
                                );
                            })
                            ->columnSpan(['default' => 1, 'xl' => 2]),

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
                            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->live()
                            ->columnSpanFull(),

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

                        Select::make('lab_price_egp')
                            ->label('ثمن الأشعة / التحليل للمريض (ج.م)')
                            ->options(fn (): array => Money::egpSelectOptions(allowZero: false))
                            ->searchable()
                            ->optionsLimit(1500)
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && empty($get('service_ids')))
                            ->required(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true)
                                && empty($get('service_ids')))
                            ->live(),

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

                        TextInput::make('lab_description')
                            ->label('وصف الأشعة أو التحليل (اختياري)')
                            ->visible(fn (Get $get): bool => in_array($this->typeValue($get), [AppointmentType::Lab->value, AppointmentType::Home->value], true))
                            ->maxLength(255),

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
        $type = $data['type'] instanceof AppointmentType ? $data['type'] : AppointmentType::from($data['type']);
        $staff = auth()->user();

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
            if ($staff && ! $staff->canAccessDoctor($doctor)) {
                throw new AuthorizationException('هذا الجهاز غير مصرح له بالحجز في هذه العيادة.');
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

            $nurse = filled($data['nurse_id'] ?? null)
                ? Employee::query()->find($data['nurse_id'])
                : null;
            $nurseFee = Money::toPiasters($data['nurse_fee_egp'] ?? 0);

            return $bookingService->createEmergency(
                $doctor,
                $data['appointment_date'],
                null,
                $data['patient_name'],
                $data['patient_phone'],
                Money::toPiasters($data['emergency_price_egp'] ?? 0),
                Money::toPiasters($data['supplies_cost_egp'] ?? 0),
                $data['emergency_description'] ?? null,
                AppointmentSource::Walkin,
                $data['notes'] ?? null,
                $payment,
                $staff,
                null,
                null,
                $nurse,
                $nurseFee,
            );
        }

        if ($type === AppointmentType::Prosthetic) {
            $doctor = Doctor::query()->findOrFail($data['doctor_id']);
            if ($staff && ! $staff->canAccessDoctor($doctor)) {
                throw new AuthorizationException('هذا الجهاز غير مصرح له بالحجز في هذه العيادة.');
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
                Money::toPiasters($data['prosthetic_price_egp'] ?? 0),
                $lab,
                $explicitZeroCost ? 0 : Money::toPiasters($data['prosthetic_cost_egp'] ?? 0),
                $data['prosthetic_description'] ?? null,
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
            );
        }

        if ($staff && ! $staff->canBookLabOnWorkstations()) {
            throw new AuthorizationException('هذا الجهاز غير مصرح له بحجز الأشعة والتحاليل.');
        }

        $payment['custom_lab_price_piasters'] = Money::toPiasters($data['lab_price_egp'] ?? 0);
        $payment['custom_lab_description'] = $data['lab_description'] ?? null;

        $appointment = $bookingService->createLab(
            $type,
            $data['service_ids'] ?? [],
            $data['appointment_date'],
            null,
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

    /**
     * @return array<string, string>
     */
    protected function allowedTypeOptions(): array
    {
        $user = auth()->user();
        $allowedSpecialties = $user?->allowedSpecialtyIds();
        $canClinics = $allowedSpecialties === null || ! empty($allowedSpecialties);
        $canEmergency = $user ? $user->canBookEmergencyOnWorkstations() : true;
        $canLab = $user ? $user->canBookLabOnWorkstations() : true;

        $options = [];
        if ($canClinics) {
            $options[AppointmentType::Clinic->value] = AppointmentType::Clinic->getLabel();
        }
        if ($canEmergency) {
            $options[AppointmentType::Emergency->value] = AppointmentType::Emergency->getLabel();
        }
        if ($canClinics) {
            $options[AppointmentType::Prosthetic->value] = AppointmentType::Prosthetic->getLabel();
        }
        if ($canLab) {
            $options[AppointmentType::Lab->value] = AppointmentType::Lab->getLabel();
            $options[AppointmentType::Home->value] = AppointmentType::Home->getLabel();
        }

        return $options;
    }

    protected function typeValue(Get $get): ?string
    {
        $type = $get('type');

        return $type instanceof AppointmentType ? $type->value : $type;
    }
}
