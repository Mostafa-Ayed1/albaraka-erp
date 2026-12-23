<?php

namespace App\Filament\Resources\Appointments\Actions;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PartnerKind;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Employee;
use App\Services\CommissionCalculator;
use App\Services\DentalLabService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class SettlementActions
{
    public static function dentalSettlement(): Action
    {
        return Action::make('dental_settlement')
            ->label('تركيبة / حساب الأسنان')
            ->color('warning')
            ->icon('heroicon-o-calculator')
            ->visible(fn (Appointment $record): bool => $record->doctor_id !== null
                && $record->status !== AppointmentStatus::Cancelled
                && (auth()->user()?->can('appointments.manage_prosthetics') ?? false))
            ->modalHeading(fn (Appointment $record): string => "حساب الأسنان والتركيبات — {$record->booking_code}")
            ->modalWidth('xl')
            ->modalSubmitActionLabel('حفظ وتحديث الحساب')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $record->loadMissing(['doctor.specialty']);
                $isStandaloneProsthetic = $record->type === AppointmentType::Prosthetic;
                $defaultConsultFee = $isStandaloneProsthetic
                    ? 0
                    : ($record->consultation_fee_piasters > 0
                        ? $record->consultation_fee_piasters
                        : ($record->doctor?->fee_piasters ?? 0));
                $defaultConsultPercent = $isStandaloneProsthetic
                    ? 0
                    : ($record->consultation_commission_percent
                        ?? ($record->doctor?->effectiveCommissionPercent() ?? 0));
                $defaultServicePrice = max(0, $record->total_piasters - $defaultConsultFee);

                return [
                    Section::make('1. الكشف (تلقائي من بيانات الطبيب)')
                        ->columns(2)
                        ->schema([
                            Placeholder::make('auto_consultation_fee')
                                ->label('سعر الكشف')
                                ->content(Money::format($defaultConsultFee)),
                            Placeholder::make('auto_consultation_percent')
                                ->label('نسبة الطبيب من الكشف')
                                ->content("{$defaultConsultPercent}%"),
                        ]),
                    Section::make('2. التركيبة (50% / 50% للمكسب)')
                        ->columns(2)
                        ->schema([
                            Select::make('service_price_egp')
                                ->label('ثمن التركيبة للمريض (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $defaultServicePrice > 0 ? $defaultServicePrice : null))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->required()
                                ->default($defaultServicePrice > 0 ? Money::toEgpInput($defaultServicePrice) : null)
                                ->live()
                                ->helperText('يُضاف تلقائياً فوق سعر الكشف لحساب إجمالي الفاتورة.'),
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
                                ->default($record->dental_lab_id)
                                ->live()
                                ->visible(fn (Get $get): bool => ! (bool) $get('explicit_zero_cost'))
                                ->required(fn (Get $get): bool => ! (bool) $get('explicit_zero_cost') && Money::toPiasters($get('prosthetic_cost_egp')) > 0),
                            Select::make('prosthetic_cost_egp')
                                ->label('تكلفة الشراء من شركة التركيبات (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->prosthetic_cost_piasters))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->default(Money::toEgpInput($record->prosthetic_cost_piasters))
                                ->live()
                                ->visible(fn (Get $get): bool => ! (bool) $get('explicit_zero_cost'))
                                ->helperText('يُخصم أولاً ويُضاف تراكمياً لحساب الشركة.'),
                            Toggle::make('explicit_zero_cost')
                                ->label('بدون تكلفة شركة (صفر صريح)')
                                ->default((bool) $record->explicit_zero_cost)
                                ->inline(false)
                                ->live(),
                            TextInput::make('zero_cost_reason')
                                ->label('سبب تسجيل التكلفة صفر')
                                ->default($record->zero_cost_reason)
                                ->visible(fn (Get $get): bool => (bool) $get('explicit_zero_cost'))
                                ->required(fn (Get $get): bool => (bool) $get('explicit_zero_cost'))
                                ->maxLength(255),
                            Select::make('nurse_id')
                                ->label('الممرضة (اختياري)')
                                ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()
                                ->preload()
                                ->default($record->nurse_id)
                                ->required(fn (Get $get): bool => Money::toPiasters($get('nurse_fee_egp') ?? 0) > 0)
                                ->live(),
                            Select::make('nurse_fee_egp')
                                ->label('أجر الممرضة المخصوم قبل القسمة (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->nurse_fee_piasters))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->default(Money::toEgpInput($record->nurse_fee_piasters))
                                ->live(),
                            TextInput::make('prosthetic_description')
                                ->label('نوع / وصف التركيبة')
                                ->placeholder('طربوش زيركون / تركيبة بورسلين...')
                                ->default($record->prosthetic_description)
                                ->maxLength(255),
                        ]),
                    Section::make('التقسيم التلقائي (الكشف أولاً ثم صافي التركيبة 50% / 50%)')
                        ->schema([
                            Placeholder::make('split_preview')
                                ->label('')
                                ->content(function (Get $get) use ($defaultConsultFee, $defaultConsultPercent): HtmlString {
                                    $servicePrice = max(0, Money::toPiasters($get('service_price_egp')));
                                    $total = $defaultConsultFee + $servicePrice;
                                    $prosthetic = (bool) $get('explicit_zero_cost') ? 0 : max(0, Money::toPiasters($get('prosthetic_cost_egp')));
                                    $nurseFee = max(0, Money::toPiasters($get('nurse_fee_egp') ?? 0));

                                    $splits = app(CommissionCalculator::class)->calculateWithConsultation(
                                        $total,
                                        $defaultConsultFee,
                                        $defaultConsultPercent,
                                        $prosthetic,
                                        $nurseFee,
                                        DentalLabService::DENTAL_PROCEDURE_COMMISSION_PERCENT,
                                    );

                                    return new HtmlString(sprintf(
                                        '<div class="space-y-1 text-sm">
                                            <div>إجمالي الفاتورة التلقائي (كشف + تركيبة): <strong>%s</strong></div>
                                            <div>1) الكشف (<strong>%s</strong>): دكتور (%d%%) <strong>%s</strong> · مركز <strong>%s</strong></div>
                                            <div>2) صافي التركيبة (<strong>%s</strong> − <strong>%s</strong> تكلفة − <strong>%s</strong> تمريض = <strong>%s</strong>): دكتور (50%%) <strong>%s</strong> · مركز <strong>%s</strong></div>
                                            <div class="pt-1 border-t">الإجمالي الكلي: نصيب الطبيب <strong class="text-primary">%s</strong> · نصيب المركز <strong class="text-success">%s</strong></div>
                                        </div>',
                                        e(Money::format($total)),
                                        e(Money::format($defaultConsultFee)),
                                        $defaultConsultPercent,
                                        e(Money::format($splits['consult_doctor'])),
                                        e(Money::format($splits['consult_center'])),
                                        e(Money::format($servicePrice)),
                                        e(Money::format($prosthetic)),
                                        e(Money::format($nurseFee)),
                                        e(Money::format($splits['procedure_net'])),
                                        e(Money::format($splits['procedure_doctor'])),
                                        e(Money::format($splits['procedure_center'])),
                                        e(Money::format($splits['total_doctor'])),
                                        e(Money::format($splits['total_center'])),
                                    ));
                                }),
                        ]),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $record->loadMissing(['doctor.specialty']);
                $isStandaloneProsthetic = $record->type === AppointmentType::Prosthetic;
                $consultFee = $isStandaloneProsthetic
                    ? 0
                    : ($record->consultation_fee_piasters > 0
                        ? $record->consultation_fee_piasters
                        : ($record->doctor?->fee_piasters ?? 0));
                $consultPercent = $isStandaloneProsthetic
                    ? 0
                    : ($record->consultation_commission_percent
                        ?? ($record->doctor?->effectiveCommissionPercent() ?? 0));
                $servicePrice = Money::toPiasters($data['service_price_egp'] ?? 0);

                $explicitZeroCost = (bool) ($data['explicit_zero_cost'] ?? false);
                $lab = ! $explicitZeroCost && filled($data['dental_lab_id'] ?? null)
                    ? DentalLab::query()->find($data['dental_lab_id'])
                    : null;
                $nurse = filled($data['nurse_id'] ?? null)
                    ? Employee::query()->find($data['nurse_id'])
                    : null;

                try {
                    app(DentalLabService::class)->applyDentalSettlement(
                        $record,
                        $consultFee + $servicePrice,
                        $lab,
                        $explicitZeroCost ? 0 : Money::toPiasters($data['prosthetic_cost_egp'] ?? 0),
                        $data['prosthetic_description'] ?? null,
                        auth()->user(),
                        $consultFee,
                        $consultPercent,
                        $explicitZeroCost,
                        $data['zero_cost_reason'] ?? null,
                        $nurse,
                        Money::toPiasters($data['nurse_fee_egp'] ?? 0),
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'تعذر حفظ التسوية')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم حفظ حساب الأسنان وإضافة التركيبة لحساب الشركة')
                    ->success()
                    ->send();
            });
    }

    public static function labSettlement(): Action
    {
        return Action::make('lab_settlement')
            ->label('حساب المعمل (25% / 75%)')
            ->color('info')
            ->icon('heroicon-o-beaker')
            ->visible(fn (Appointment $record): bool => $record->status !== AppointmentStatus::Cancelled
                && (auth()->user()?->can('appointments.manage_prosthetics') ?? false))
            ->modalHeading(fn (Appointment $record): string => "حساب المعمل (داخلي / خارجي) — {$record->booking_code}")
            ->modalWidth('xl')
            ->modalSubmitActionLabel('حفظ وتحديث الحساب')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $record->loadMissing(['doctor.specialty']);
                $isClinic = $record->type === AppointmentType::Clinic && $record->doctor_id !== null;
                $defaultConsultFee = $isClinic
                    ? ($record->consultation_fee_piasters > 0 ? $record->consultation_fee_piasters : ($record->doctor?->fee_piasters ?? 0))
                    : 0;
                $defaultConsultPercent = $isClinic
                    ? ($record->consultation_commission_percent ?? ($record->doctor?->effectiveCommissionPercent() ?? 0))
                    : 0;
                $defaultServicePrice = max(0, $record->total_piasters - $defaultConsultFee);

                return [
                    Section::make('1. الكشف (تلقائي من بيانات الطبيب)')
                        ->columns(2)
                        ->visible(fn (): bool => $isClinic)
                        ->schema([
                            Placeholder::make('auto_lab_consultation_fee')
                                ->label('سعر الكشف')
                                ->content(Money::format($defaultConsultFee)),
                            Placeholder::make('auto_lab_consultation_percent')
                                ->label('نسبة الطبيب من الكشف')
                                ->content("{$defaultConsultPercent}%"),
                        ]),
                    Section::make('2. نوع الأشعة / المعمل والسعر (25% / 75%)')
                        ->columns(2)
                        ->schema([
                            Radio::make('lab_mode')
                                ->label('نوع الجهة')
                                ->options([
                                    'internal' => 'أشعة / معمل داخلي (25% للدكتور / 75% للمركز)',
                                    'external' => 'أشعة / معمل خارجي (خصم التكلفة الخارجية أولاً ثم 25% / 75%)',
                                ])
                                ->default($record->lab_mode ?? 'internal')
                                ->required()
                                ->live()
                                ->columnSpanFull(),
                            Select::make('service_price_egp')
                                ->label('ثمن الأشعة / التحليل للمريض (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $defaultServicePrice > 0 ? $defaultServicePrice : null))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->required()
                                ->default($defaultServicePrice > 0 ? Money::toEgpInput($defaultServicePrice) : null)
                                ->live()
                                ->helperText($isClinic ? 'يُضاف تلقائياً فوق سعر الكشف.' : null),
                            Select::make('doctor_id')
                                ->label('الطبيب المحوِّل / المشارك (اختياري)')
                                ->options(fn (): array => Doctor::query()->where('is_available', true)->orderBy('name')->pluck('name', 'id')->all())
                                ->searchable()
                                ->preload()
                                ->default($record->doctor_id)
                                ->visible(fn (): bool => $record->doctor_id === null),
                            Select::make('dental_lab_id')
                                ->label('مركز الأشعة / المعمل الخارجي')
                                ->options(fn (): array => DentalLab::query()
                                    ->where('is_active', true)
                                    ->where('kind', PartnerKind::ExternalLab->value)
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all())
                                ->searchable()
                                ->preload()
                                ->default($record->dental_lab_id)
                                ->visible(fn (Get $get): bool => $get('lab_mode') === 'external')
                                ->required(fn (Get $get): bool => $get('lab_mode') === 'external' && Money::toPiasters($get('external_cost_egp')) > 0),
                            Select::make('external_cost_egp')
                                ->label('تكلفة الأشعة / التحليل من الجهة الخارجية (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->prosthetic_cost_piasters))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->default(Money::toEgpInput($record->prosthetic_cost_piasters))
                                ->live()
                                ->visible(fn (Get $get): bool => $get('lab_mode') === 'external')
                                ->required(fn (Get $get): bool => $get('lab_mode') === 'external'),
                            TextInput::make('description')
                                ->label('وصف الأشعة أو التحليل (اختياري)')
                                ->default($record->prosthetic_description)
                                ->maxLength(255)
                                ->columnSpanFull(),
                        ]),
                    Section::make('التقسيم التلقائي (الكشف أولاً ثم المعمل 25% / 75%)')
                        ->schema([
                            Placeholder::make('lab_split_preview')
                                ->label('')
                                ->content(function (Get $get) use ($defaultConsultFee, $defaultConsultPercent): HtmlString {
                                    $servicePrice = max(0, Money::toPiasters($get('service_price_egp')));
                                    $total = $defaultConsultFee + $servicePrice;
                                    $isExternal = $get('lab_mode') === 'external';
                                    $extCost = $isExternal ? max(0, Money::toPiasters($get('external_cost_egp'))) : 0;

                                    $splits = app(CommissionCalculator::class)->calculateWithConsultation(
                                        $total,
                                        $defaultConsultFee,
                                        $defaultConsultPercent,
                                        $extCost,
                                        0,
                                        DentalLabService::LAB_DOCTOR_COMMISSION_PERCENT,
                                    );

                                    $extLine = $isExternal
                                        ? sprintf(' · تكلفة المعمل الخارجي: <strong class="text-warning">- %s</strong>', e(Money::format($extCost)))
                                        : '';

                                    return new HtmlString(sprintf(
                                        '<div class="space-y-1 text-sm">
                                            <div>إجمالي الفاتورة التلقائي: <strong>%s</strong></div>
                                            <div>1) الكشف (<strong>%s</strong>): دكتور (%d%%) <strong>%s</strong> · مركز <strong>%s</strong></div>
                                            <div>2) صافي المعمل (<strong>%s</strong>%s = <strong>%s</strong>): دكتور (25%%) <strong>%s</strong> · مركز (75%%) <strong>%s</strong></div>
                                            <div class="pt-1 border-t">الإجمالي الكلي: نصيب الطبيب <strong class="text-primary">%s</strong> · نصيب المركز <strong class="text-success">%s</strong></div>
                                        </div>',
                                        e(Money::format($total)),
                                        e(Money::format($defaultConsultFee)),
                                        $defaultConsultPercent,
                                        e(Money::format($splits['consult_doctor'])),
                                        e(Money::format($splits['consult_center'])),
                                        e(Money::format($servicePrice)),
                                        $extLine,
                                        e(Money::format($splits['procedure_net'])),
                                        e(Money::format($splits['procedure_doctor'])),
                                        e(Money::format($splits['procedure_center'])),
                                        e(Money::format($splits['total_doctor'])),
                                        e(Money::format($splits['total_center'])),
                                    ));
                                }),
                        ]),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $record->loadMissing(['doctor.specialty']);
                $isClinic = $record->type === AppointmentType::Clinic && $record->doctor_id !== null;
                $consultFee = $isClinic
                    ? ($record->consultation_fee_piasters > 0 ? $record->consultation_fee_piasters : ($record->doctor?->fee_piasters ?? 0))
                    : 0;
                $consultPercent = $isClinic
                    ? ($record->consultation_commission_percent ?? ($record->doctor?->effectiveCommissionPercent() ?? 0))
                    : 0;
                $servicePrice = Money::toPiasters($data['service_price_egp'] ?? 0);

                $lab = ($data['lab_mode'] ?? 'internal') === 'external' && filled($data['dental_lab_id'] ?? null)
                    ? DentalLab::query()->find($data['dental_lab_id'])
                    : null;

                $doctor = filled($data['doctor_id'] ?? null)
                    ? Doctor::query()->find($data['doctor_id'])
                    : null;

                try {
                    app(DentalLabService::class)->applyLabSettlement(
                        $record,
                        $consultFee + $servicePrice,
                        $data['lab_mode'] ?? 'internal',
                        $lab,
                        Money::toPiasters($data['external_cost_egp'] ?? 0),
                        $data['description'] ?? null,
                        $doctor,
                        auth()->user(),
                        $consultFee,
                        $consultPercent,
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'تعذر حفظ حساب المعمل')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم حفظ حساب المعمل بنجاح')
                    ->success()
                    ->send();
            });
    }

    public static function manageEmergency(): Action
    {
        return Action::make('manage_emergency')
            ->label('المستلزمات وتسوية الطوارئ')
            ->color('danger')
            ->icon(Heroicon::OutlinedHeart)
            ->visible(function (Appointment $record): bool {
                if ($record->status === AppointmentStatus::Cancelled) {
                    return false;
                }
                if (! (auth()->user()?->can('appointments.manage_prosthetics') ?? false)) {
                    return false;
                }
                if ($record->type === AppointmentType::Emergency) {
                    return true;
                }
                $record->loadMissing('doctor.specialty');

                return $record->doctor?->specialty?->slug === 'emergency'
                    || str_contains((string) $record->doctor?->specialty?->name, 'طوارئ');
            })
            ->modalHeading(fn (Appointment $record): string => "تسوية الطوارئ والمستلزمات — {$record->booking_code}")
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('حفظ التسوية')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $record->loadMissing('doctor.specialty');

                return [
                    Select::make('doctor_id')
                        ->label('الطبيب (اختياري — للنسبة 50%)')
                        ->options(fn (): array => Doctor::query()->where('is_available', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->preload()
                        ->default($record->doctor_id)
                        ->live(),

                    Select::make('invoice_total_egp')
                        ->label('إجمالي المبلغ من المريض (ج.م)')
                        ->options(fn (): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $record->total_piasters))
                        ->searchable()
                        ->optionsLimit(1500)
                        ->default(Money::toEgpInput($record->total_piasters))
                        ->required()
                        ->live(),

                    Select::make('supplies_cost_egp')
                        ->label('مبلغ المستلزمات المخصوم أولاً (ج.م)')
                        ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->supplies_cost_piasters))
                        ->searchable()
                        ->optionsLimit(1500)
                        ->default(Money::toEgpInput($record->supplies_cost_piasters))
                        ->required()
                        ->live()
                        ->rules([
                            fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                                $total = Money::toPiasters($get('invoice_total_egp'));
                                $supplies = Money::toPiasters($value);
                                if ($supplies < 0) {
                                    $fail('مبلغ المستلزمات لا يمكن أن يكون سالباً.');
                                } elseif ($supplies > $total) {
                                    $fail('مبلغ المستلزمات أكبر من إجمالي الفاتورة.');
                                }
                            },
                        ]),

                    Select::make('nurse_id')
                        ->label('الممرضة (اختياري)')
                        ->options(fn (): array => Employee::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->preload()
                        ->default($record->nurse_id)
                        ->required(fn (Get $get): bool => Money::toPiasters($get('nurse_fee_egp') ?? 0) > 0)
                        ->live(),

                    Select::make('nurse_fee_egp')
                        ->label('أجر الممرضة المخصوم أولاً (ج.م)')
                        ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->nurse_fee_piasters))
                        ->searchable()
                        ->optionsLimit(1500)
                        ->default(Money::toEgpInput($record->nurse_fee_piasters))
                        ->live(),

                    Placeholder::make('emergency_split_preview')
                        ->label('ملخص التوزيع (50% دكتور / 50% مركز)')
                        ->content(function (Get $get): HtmlString {
                            $total = Money::toPiasters($get('invoice_total_egp'));
                            $supplies = min($total, max(0, Money::toPiasters($get('supplies_cost_egp'))));
                            $nurseFee = min(max(0, $total - $supplies), max(0, Money::toPiasters($get('nurse_fee_egp') ?? 0)));
                            $split = app(CommissionCalculator::class)->calculateEmergency(
                                $total,
                                $supplies,
                                $nurseFee,
                                filled($get('doctor_id')),
                            );

                            return new HtmlString(
                                'الصافي بعد المستلزمات والتمريض: <strong>' . e(Money::format($split['net'])) . '</strong> · '
                                . 'نصيب الطبيب (50%): <strong>' . e(Money::format($split['doctor'])) . '</strong> · '
                                . 'نصيب المركز: <strong>' . e(Money::format($split['center'])) . '</strong>'
                            );
                        }),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $doctor = filled($data['doctor_id'] ?? null)
                    ? Doctor::query()->find($data['doctor_id'])
                    : null;
                $nurse = filled($data['nurse_id'] ?? null)
                    ? Employee::query()->find($data['nurse_id'])
                    : null;

                try {
                    app(DentalLabService::class)->applyEmergencySettlement(
                        $record,
                        Money::toPiasters($data['invoice_total_egp'] ?? 0),
                        Money::toPiasters($data['supplies_cost_egp'] ?? 0),
                        $doctor,
                        auth()->user(),
                        $nurse,
                        Money::toPiasters($data['nurse_fee_egp'] ?? 0),
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'تعذر حفظ تسوية الطوارئ')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم حفظ تسوية الطوارئ والمستلزمات بنجاح')
                    ->success()
                    ->send();
            });
    }
}
