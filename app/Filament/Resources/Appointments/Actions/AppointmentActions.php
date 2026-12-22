<?php

namespace App\Filament\Resources\Appointments\Actions;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PartnerKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Setting;
use App\Services\BookingService;
use App\Services\DentalLabService;
use App\Services\PaymentService;
use App\Support\Money;
use App\Support\SlotFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class AppointmentActions
{
    public static function confirm(): Action
    {
        return Action::make('confirm')
            ->label('تأكيد الحجز')
            ->color('success')
            ->icon('heroicon-o-check-circle')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Pending
                && (auth()->user()?->can('appointments.confirm') ?? false))
            ->modalHeading(fn (Appointment $record): string => "تأكيد الحجز {$record->booking_code}")
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('تأكيد الحجز')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $record->loadMissing(['doctor', 'items']);
                $remaining = $record->remaining_piasters;
                $remainingEgp = Money::toEgpInput($remaining);
                $doctorOrService = $record->doctor
                    ? $record->doctor->name
                    : ($record->items->pluck('item_name_snapshot')->implode('، ') ?: $record->type->getLabel());
                $itemsList = $record->items
                    ->map(fn ($item): string => e($item->item_name_snapshot) . ' (' . Money::format($item->line_total_piasters) . ')')
                    ->implode('<br>');
                $transferPhone = Setting::getValue('payment_transfer_phone', '') ?: '01099979901';
                $preferredLabel = $record->preferred_payment_method?->getLabel() ?? 'غير محدد';
                if (filled($record->payment_reference_note)) {
                    $preferredLabel .= ' — مرجع: ' . $record->payment_reference_note;
                }

                return [
                    Section::make('ملخص الحجز')
                        ->columns(2)
                        ->schema([
                            Placeholder::make('summary_patient')
                                ->label('المريض')
                                ->content(fn (): HtmlString => new HtmlString(
                                    e($record->patient_name) . ' — <span dir="ltr">' . e($record->patient_phone) . '</span>'
                                )),
                            Placeholder::make('summary_doctor')
                                ->label('الطبيب / الخدمة')
                                ->content($doctorOrService),
                            Placeholder::make('summary_datetime')
                                ->label('الموعد')
                                ->content($record->appointment_date->format('Y-m-d') . ' · ' . SlotFormatter::toArabic12h($record->slot_time)),
                            Placeholder::make('summary_total')
                                ->label('الإجمالي')
                                ->content(fn (): HtmlString => new HtmlString(
                                    '<span class="text-lg font-bold text-primary">' . e(Money::format($record->total_piasters)) . '</span>'
                                )),
                            Placeholder::make('summary_preferred_payment')
                                ->label('اختيار المريض للدفع')
                                ->content($preferredLabel)
                                ->columnSpanFull(),
                            Placeholder::make('summary_items')
                                ->label('البنود')
                                ->content(fn (): HtmlString => new HtmlString($itemsList ?: '—'))
                                ->columnSpanFull(),
                        ]),

                    Section::make('حالة الدفع')
                        ->schema([
                            Radio::make('payment_choice')
                                ->label('اختيار الدفع')
                                ->options([
                                    'unpaid' => 'لم يدفع بعد',
                                    'partial' => 'دفع جزء من المبلغ',
                                    'full' => 'دفع المبلغ بالكامل',
                                ])
                                ->default('unpaid')
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Set $set, ?string $state) => $state === 'full' ? $set('amount_egp', $remainingEgp) : null),

                            Select::make('amount_egp')
                                ->label('المبلغ المدفوع (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $remaining))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->live()
                                ->visible(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true))
                                ->disabled(fn (Get $get): bool => $get('payment_choice') === 'full')
                                ->dehydrated()
                                ->required(fn (Get $get): bool => $get('payment_choice') === 'partial')
                                ->rules([
                                    fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $remaining): void {
                                        if ($get('payment_choice') !== 'partial') {
                                            return;
                                        }
                                        $piasters = Money::toPiasters($value);
                                        if ($piasters <= 0) {
                                            $fail('يجب أن يكون المبلغ أكبر من صفر.');
                                        } elseif ($piasters > $remaining) {
                                            $fail('المبلغ أكبر من المتبقي.');
                                        } elseif ($piasters === $remaining) {
                                            $fail('للسداد الكامل اختر "دفع المبلغ بالكامل".');
                                        }
                                    },
                                ]),

                            Select::make('method')
                                ->label('طريقة الدفع')
                                ->options(PaymentMethod::class)
                                ->default($record->preferred_payment_method?->value ?? PaymentMethod::Cash->value)
                                ->live()
                                ->helperText(function (Get $get) use ($transferPhone): ?string {
                                    $val = $get('method') instanceof PaymentMethod ? $get('method')->value : $get('method');

                                    return in_array($val, [PaymentMethod::Wallet->value, PaymentMethod::Instapay->value], true)
                                        ? "رقم المركز للتحويل (إنستاباي / فودافون كاش): {$transferPhone}"
                                        : null;
                                })
                                ->visible(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true))
                                ->required(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)),

                            TextInput::make('reference')
                                ->label('رقم العملية / المرجع')
                                ->default($record->payment_reference_note)
                                ->visible(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)
                                    && filled($get('method'))
                                    && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value))
                                ->required(fn (Get $get): bool => in_array($get('payment_choice'), ['partial', 'full'], true)
                                    && filled($get('method'))
                                    && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value))
                                ->validationMessages([
                                    'required' => 'اكتب رقم العملية.',
                                ]),

                            Placeholder::make('live_payment_preview')
                                ->label('ملخص السداد')
                                ->content(function (Get $get) use ($remaining): string {
                                    $choice = $get('payment_choice') ?? 'unpaid';
                                    $nowPaid = match ($choice) {
                                        'full' => $remaining,
                                        'partial' => min($remaining, max(0, Money::toPiasters($get('amount_egp')))),
                                        default => 0,
                                    };
                                    $afterRemaining = max(0, $remaining - $nowPaid);

                                    return 'المدفوع الآن: ' . Money::format($nowPaid) . ' · المتبقي بعد الدفع: ' . Money::format($afterRemaining);
                                }),

                            TextInput::make('note')
                                ->label('ملاحظة الدفع (اختياري)')
                                ->maxLength(255),

                            Toggle::make('open_whatsapp')
                                ->label('فتح واتساب بعد التأكيد')
                                ->default(true),
                        ]),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $choice = $data['payment_choice'] ?? 'unpaid';
                $amountPiasters = match ($choice) {
                    'full' => $record->remaining_piasters,
                    'partial' => Money::toPiasters($data['amount_egp'] ?? 0),
                    default => null,
                };
                $method = isset($data['method']) && $data['method'] !== null
                    ? ($data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']))
                    : null;

                /** @var BookingService $bookingService */
                $bookingService = app(BookingService::class);

                try {
                    $confirmed = $bookingService->confirmAppointment(
                        $record,
                        $choice,
                        $amountPiasters,
                        $method,
                        $data['reference'] ?? null,
                        $data['note'] ?? null,
                        auth()->user(),
                    );
                } catch (ValidationException $e) {
                    $firstError = collect($e->errors())->flatten()->first() ?? 'بيانات غير صحيحة.';
                    Notification::make()
                        ->title($firstError)
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                if ($confirmed === null) {
                    Notification::make()
                        ->title('الحجز اتغيّر بالفعل')
                        ->warning()
                        ->send();

                    return;
                }

                $body = sprintf(
                    'المدفوع %s من %s (المتبقي %s)',
                    Money::format($confirmed->paid_piasters),
                    Money::format($confirmed->total_piasters),
                    Money::format($confirmed->remaining_piasters),
                );

                $notification = Notification::make()
                    ->title("تم تأكيد الحجز {$confirmed->booking_code}")
                    ->body($body)
                    ->success();

                if (! empty($data['open_whatsapp'])) {
                    $notification->actions([
                        Action::make('whatsapp')
                            ->label('إرسال على واتساب')
                            ->url($bookingService->whatsappUrl($confirmed))
                            ->openUrlInNewTab(),
                    ]);
                }

                $notification->send();
            });
    }

    public static function recordPayment(): Action
    {
        return Action::make('record_payment')
            ->label('تسجيل دفعة')
            ->color('primary')
            ->icon('heroicon-o-banknotes')
            ->visible(fn (Appointment $record): bool => in_array($record->status, [AppointmentStatus::Confirmed, AppointmentStatus::Visited], true)
                && $record->remaining_piasters > 0
                && (auth()->user()?->can('payments.create') ?? false))
            ->modalHeading(fn (Appointment $record): string => "تسجيل دفعة — {$record->booking_code}")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('تسجيل الدفعة')
            ->modalCancelActionLabel('رجوع')
            ->schema(fn (Appointment $record): array => [
                Placeholder::make('remaining_info')
                    ->label('المتبقي على الحجز')
                    ->content(Money::format($record->remaining_piasters)),
                Select::make('amount_egp')
                    ->label('المبلغ (ج.م)')
                    ->options(fn (): array => Money::egpSelectOptions(allowZero: false, extraPiasters: $record->remaining_piasters))
                    ->searchable()
                    ->optionsLimit(1500)
                    ->required()
                    ->default(Money::toEgpInput($record->remaining_piasters))
                    ->rules([
                        fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                            $piasters = Money::toPiasters($value);
                            if ($piasters <= 0) {
                                $fail('يجب أن يكون المبلغ أكبر من صفر.');
                            } elseif ($piasters > $record->remaining_piasters) {
                                $fail('المبلغ أكبر من المتبقي.');
                            }
                        },
                    ]),
                Select::make('method')
                    ->label('طريقة الدفع')
                    ->options(PaymentMethod::class)
                    ->default($record->preferred_payment_method?->value ?? PaymentMethod::Cash->value)
                    ->required()
                    ->live()
                    ->helperText(function (Get $get): ?string {
                        $val = $get('method') instanceof PaymentMethod ? $get('method')->value : $get('method');
                        $transferPhone = Setting::getValue('payment_transfer_phone', '') ?: '01099979901';

                        return in_array($val, [PaymentMethod::Wallet->value, PaymentMethod::Instapay->value], true)
                            ? "رقم المركز للتحويل (إنستاباي / فودافون كاش): {$transferPhone}"
                            : null;
                    }),
                TextInput::make('reference')
                    ->label('رقم العملية / المرجع')
                    ->visible(fn (Get $get): bool => filled($get('method')) && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value))
                    ->required(fn (Get $get): bool => filled($get('method')) && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value))
                    ->validationMessages([
                        'required' => 'اكتب رقم العملية.',
                    ]),
                TextInput::make('note')
                    ->label('ملاحظة (اختياري)')
                    ->maxLength(255),
            ])
            ->action(function (Appointment $record, array $data, Action $action): void {
                $method = $data['method'] instanceof PaymentMethod
                    ? $data['method']
                    : PaymentMethod::from($data['method']);

                try {
                    app(PaymentService::class)->record(
                        $record,
                        PaymentKind::Payment,
                        Money::toPiasters($data['amount_egp']),
                        $method,
                        $data['reference'] ?? null,
                        $data['note'] ?? null,
                        auth()->user(),
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'خطأ في البيانات')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم تسجيل الدفعة بنجاح')
                    ->success()
                    ->send();
            });
    }

    public static function markVisited(): Action
    {
        return Action::make('mark_visited')
            ->label('تم الحضور')
            ->color('info')
            ->icon('heroicon-o-check-badge')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Confirmed
                && (auth()->user()?->can('appointments.visit') ?? false))
            ->modalHeading(fn (Appointment $record): string => "تسجيل حضور {$record->booking_code}")
            ->modalSubmitActionLabel('تأكيد الحضور')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $remaining = $record->remaining_piasters;

                if ($remaining === 0) {
                    return [
                        Placeholder::make('all_paid')
                            ->label('حالة السداد')
                            ->content('تم سداد المبلغ بالكامل — هل تريد تأكيد حضور المريض؟'),
                    ];
                }

                $options = ['pay_now' => 'سداد المتبقي الآن (' . Money::format($remaining) . ')'];
                if (auth()->user()?->can('appointments.allow_unpaid_visit')) {
                    $options['allow_unpaid'] = 'السماح بالدخول بدون سداد كامل';
                }

                return [
                    Placeholder::make('remaining_notice')
                        ->label('المتبقي غير المسدد')
                        ->content(Money::format($remaining)),
                    Radio::make('visit_mode')
                        ->label('إجراء السداد')
                        ->options($options)
                        ->default('pay_now')
                        ->required()
                        ->live(),
                    Select::make('method')
                        ->label('طريقة الدفع')
                        ->options(PaymentMethod::class)
                        ->default(PaymentMethod::Cash->value)
                        ->live()
                        ->visible(fn (Get $get): bool => ($get('visit_mode') ?? 'pay_now') === 'pay_now')
                        ->required(fn (Get $get): bool => ($get('visit_mode') ?? 'pay_now') === 'pay_now'),
                    TextInput::make('reference')
                        ->label('رقم العملية / المرجع')
                        ->visible(fn (Get $get): bool => ($get('visit_mode') ?? 'pay_now') === 'pay_now'
                            && filled($get('method'))
                            && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value))
                        ->required(fn (Get $get): bool => ($get('visit_mode') ?? 'pay_now') === 'pay_now'
                            && filled($get('method'))
                            && (($get('method') instanceof PaymentMethod ? $get('method')->value : $get('method')) !== PaymentMethod::Cash->value)),
                    Textarea::make('unpaid_visit_reason')
                        ->label('سبب السماح بالدخول بدون سداد كامل')
                        ->visible(fn (Get $get): bool => $get('visit_mode') === 'allow_unpaid')
                        ->required(fn (Get $get): bool => $get('visit_mode') === 'allow_unpaid')
                        ->rows(2),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $payRemaining = ($data['visit_mode'] ?? 'pay_now') === 'pay_now' && $record->remaining_piasters > 0;
                $method = isset($data['method']) && $data['method'] !== null
                    ? ($data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']))
                    : null;

                try {
                    app(BookingService::class)->markVisited(
                        $record,
                        $payRemaining,
                        $method,
                        $data['reference'] ?? null,
                        null,
                        $data['unpaid_visit_reason'] ?? null,
                        auth()->user(),
                    );
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title($e->getMessage() ?: 'تعذر تسجيل الحضور')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم تسجيل حضور المريض')
                    ->success()
                    ->send();
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('إلغاء')
            ->color('danger')
            ->icon('heroicon-o-x-circle')
            ->visible(function (Appointment $record): bool {
                if (! in_array($record->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                    return false;
                }

                $user = auth()->user();
                if (! $user) {
                    return false;
                }

                return $record->paid_piasters > 0
                    ? ($user->can('appointments.cancel_paid') && $user->can('payments.refund'))
                    : $user->can('appointments.cancel_unpaid');
            })
            ->modalHeading(fn (Appointment $record): string => "إلغاء الحجز {$record->booking_code}")
            ->modalSubmitActionLabel('تأكيد الإلغاء')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $fields = [
                    Select::make('reason_preset')
                        ->label('سبب الإلغاء')
                        ->options([
                            'اعتذار المريض' => 'اعتذار المريض',
                            'عدم رد المريض' => 'عدم رد المريض',
                            'اعتذار الطبيب' => 'اعتذار الطبيب',
                            'تغيير الموعد' => 'تغيير الموعد',
                            'other' => 'سبب آخر',
                        ])
                        ->required()
                        ->live(),
                    Textarea::make('reason_custom')
                        ->label('تفاصيل سبب الإلغاء')
                        ->visible(fn (Get $get): bool => $get('reason_preset') === 'other')
                        ->required(fn (Get $get): bool => $get('reason_preset') === 'other')
                        ->rows(2),
                ];

                if ($record->paid_piasters > 0) {
                    $fields[] = Placeholder::make('paid_notice')
                        ->label('المبلغ المدفوع')
                        ->content(Money::format($record->paid_piasters));
                    $fields[] = Select::make('refund_amount_egp')
                        ->label('مبلغ الاسترداد (ج.م)')
                        ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->paid_piasters))
                        ->searchable()
                        ->optionsLimit(1500)
                        ->required()
                        ->default(Money::toEgpInput($record->paid_piasters))
                        ->live()
                        ->rules([
                            fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                                $piasters = Money::toPiasters($value);
                                if ($piasters < 0 || $piasters > $record->paid_piasters) {
                                    $fail('مبلغ الاسترداد يجب أن يكون بين 0 و ' . Money::format($record->paid_piasters));
                                }
                            },
                        ]);
                    $fields[] = Select::make('refund_method')
                        ->label('طريقة الاسترداد')
                        ->options(PaymentMethod::class)
                        ->default(PaymentMethod::Cash->value)
                        ->live()
                        ->visible(fn (Get $get): bool => Money::toPiasters($get('refund_amount_egp')) > 0)
                        ->required(fn (Get $get): bool => Money::toPiasters($get('refund_amount_egp')) > 0);
                    $fields[] = TextInput::make('refund_reference')
                        ->label('رقم عملية الاسترداد')
                        ->visible(fn (Get $get): bool => Money::toPiasters($get('refund_amount_egp')) > 0
                            && filled($get('refund_method'))
                            && (($get('refund_method') instanceof PaymentMethod ? $get('refund_method')->value : $get('refund_method')) !== PaymentMethod::Cash->value))
                        ->required(fn (Get $get): bool => Money::toPiasters($get('refund_amount_egp')) > 0
                            && filled($get('refund_method'))
                            && (($get('refund_method') instanceof PaymentMethod ? $get('refund_method')->value : $get('refund_method')) !== PaymentMethod::Cash->value));
                }

                return $fields;
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $reason = $data['reason_preset'] === 'other'
                    ? (string) ($data['reason_custom'] ?? '')
                    : (string) ($data['reason_preset'] ?? '');

                $refundPiasters = $record->paid_piasters > 0
                    ? Money::toPiasters($data['refund_amount_egp'] ?? 0)
                    : 0;

                $refundMethod = isset($data['refund_method']) && $data['refund_method'] !== null
                    ? ($data['refund_method'] instanceof PaymentMethod ? $data['refund_method'] : PaymentMethod::from($data['refund_method']))
                    : null;

                try {
                    app(BookingService::class)->cancelAppointment(
                        $record,
                        $reason,
                        $refundPiasters,
                        $refundMethod,
                        $data['refund_reference'] ?? null,
                        auth()->user(),
                    );
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title($e->getMessage() ?: 'تعذر إلغاء الحجز')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم إلغاء الحجز')
                    ->success()
                    ->send();
            });
    }

    public static function whatsapp(): Action
    {
        return Action::make('whatsapp')
            ->label('واتساب')
            ->color('gray')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->url(fn (Appointment $record): string => app(BookingService::class)->whatsappUrl($record), shouldOpenInNewTab: true);
    }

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
                                ->required(fn (Get $get): bool => Money::toPiasters($get('prosthetic_cost_egp')) > 0),
                            Select::make('prosthetic_cost_egp')
                                ->label('تكلفة الشراء من شركة التركيبات (ج.م)')
                                ->options(fn (): array => Money::egpSelectOptions(allowZero: true, extraPiasters: $record->prosthetic_cost_piasters))
                                ->searchable()
                                ->optionsLimit(1500)
                                ->default(Money::toEgpInput($record->prosthetic_cost_piasters))
                                ->live()
                                ->helperText('يُخصم أولاً ويُضاف تراكمياً لحساب الشركة.'),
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
                                    $prosthetic = max(0, Money::toPiasters($get('prosthetic_cost_egp')));

                                    $cDoc = ($defaultConsultFee > 0 && $defaultConsultPercent > 0)
                                        ? intdiv(($defaultConsultFee * $defaultConsultPercent) + 50, 100)
                                        : 0;
                                    $cCenter = $defaultConsultFee - $cDoc;

                                    $procNet = max(0, $servicePrice - $prosthetic);
                                    $pDoc = intdiv(($procNet * 50) + 50, 100);
                                    $pCenter = $procNet - $pDoc;

                                    return new HtmlString(sprintf(
                                        '<div class="space-y-1 text-sm">
                                            <div>إجمالي الفاتورة التلقائي (كشف + تركيبة): <strong>%s</strong></div>
                                            <div>1) الكشف (<strong>%s</strong>): دكتور (%d%%) <strong>%s</strong> · مركز <strong>%s</strong></div>
                                            <div>2) صافي التركيبة (<strong>%s</strong> − <strong>%s</strong> = <strong>%s</strong>): دكتور (50%%) <strong>%s</strong> · مركز <strong>%s</strong></div>
                                            <div class="pt-1 border-t">الإجمالي الكلي: نصيب الطبيب <strong class="text-primary">%s</strong> · نصيب المركز <strong class="text-success">%s</strong></div>
                                        </div>',
                                        e(Money::format($total)),
                                        e(Money::format($defaultConsultFee)),
                                        $defaultConsultPercent,
                                        e(Money::format($cDoc)),
                                        e(Money::format($cCenter)),
                                        e(Money::format($servicePrice)),
                                        e(Money::format($prosthetic)),
                                        e(Money::format($procNet)),
                                        e(Money::format($pDoc)),
                                        e(Money::format($pCenter)),
                                        e(Money::format($cDoc + $pDoc)),
                                        e(Money::format($cCenter + $pCenter)),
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

                $lab = filled($data['dental_lab_id'] ?? null)
                    ? DentalLab::query()->find($data['dental_lab_id'])
                    : null;

                try {
                    app(DentalLabService::class)->applyDentalSettlement(
                        $record,
                        $consultFee + $servicePrice,
                        $lab,
                        Money::toPiasters($data['prosthetic_cost_egp'] ?? 0),
                        $data['prosthetic_description'] ?? null,
                        auth()->user(),
                        $consultFee,
                        $consultPercent,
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

                                    $cDoc = ($defaultConsultFee > 0 && $defaultConsultPercent > 0)
                                        ? intdiv(($defaultConsultFee * $defaultConsultPercent) + 50, 100)
                                        : 0;
                                    $cCenter = $defaultConsultFee - $cDoc;

                                    $labNet = max(0, $servicePrice - $extCost);
                                    $lDoc = intdiv(($labNet * 25) + 50, 100);
                                    $lCenter = $labNet - $lDoc;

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
                                        e(Money::format($cDoc)),
                                        e(Money::format($cCenter)),
                                        e(Money::format($servicePrice)),
                                        $extLine,
                                        e(Money::format($labNet)),
                                        e(Money::format($lDoc)),
                                        e(Money::format($lCenter)),
                                        e(Money::format($cDoc + $lDoc)),
                                        e(Money::format($cCenter + $lCenter)),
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
                    ->title('تم حفظ حساب المعمل وتحديث الأرصدة')
                    ->success()
                    ->send();
            });
    }

    public static function printReceipt(): Action
    {
        return Action::make('print_receipt')
            ->label('طباعة ريسيت')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->action(function (Appointment $record, Component $livewire): void {
                $livewire->dispatch(
                    'brk-print-receipt',
                    url: route('appointments.receipt', $record) . '?embed=1&_t=' . time(),
                );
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

                    Placeholder::make('emergency_split_preview')
                        ->label('ملخص التوزيع (50% دكتور / 50% مركز)')
                        ->content(function (Get $get): HtmlString {
                            $total = Money::toPiasters($get('invoice_total_egp'));
                            $supplies = min($total, max(0, Money::toPiasters($get('supplies_cost_egp'))));
                            $net = max(0, $total - $supplies);
                            $hasDoctor = filled($get('doctor_id'));
                            $docShare = $hasDoctor ? intdiv(($net * 50) + 50, 100) : 0;
                            $centerShare = $net - $docShare;

                            return new HtmlString(
                                'الصافي بعد المستلزمات: <strong>' . e(Money::format($net)) . '</strong> · '
                                . 'نصيب الطبيب (50%): <strong>' . e(Money::format($docShare)) . '</strong> · '
                                . 'نصيب المركز: <strong>' . e(Money::format($centerShare)) . '</strong>'
                            );
                        }),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $doctor = filled($data['doctor_id'] ?? null)
                    ? Doctor::query()->find($data['doctor_id'])
                    : null;

                try {
                    app(DentalLabService::class)->applyEmergencySettlement(
                        $record,
                        Money::toPiasters($data['invoice_total_egp'] ?? 0),
                        Money::toPiasters($data['supplies_cost_egp'] ?? 0),
                        $doctor,
                        auth()->user(),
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
