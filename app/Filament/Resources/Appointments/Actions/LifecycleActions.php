<?php

namespace App\Filament\Resources\Appointments\Actions;

use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Setting;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\SlotService;
use App\Support\Money;
use App\Support\SlotFormatter;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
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
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class LifecycleActions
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

                            TextInput::make('amount_egp')
                                ->label('المبلغ المدفوع (ج.م)')
                                ->numeric()
                                ->minValue(0.01)
                                ->step('any')
                                ->suffix('ج.م')
                                ->placeholder('اكتب أو اختر...')
                                ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: false, extraPiasters: $remaining))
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
                TextInput::make('amount_egp')
                    ->label('المبلغ (ج.م)')
                    ->numeric()
                    ->minValue(0.01)
                    ->step('any')
                    ->suffix('ج.م')
                    ->placeholder('اكتب أو اختر...')
                    ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: false, extraPiasters: $record->remaining_piasters))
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

    public static function reschedule(): Action
    {
        return Action::make('reschedule')
            ->label('إعادة جدولة')
            ->color('warning')
            ->icon('heroicon-o-calendar')
            ->visible(fn (Appointment $record): bool => in_array($record->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)
                && ((auth()->user()?->can('appointments.update') ?? false) || (auth()->user()?->can('appointments.confirm') ?? false)))
            ->modalHeading(fn (Appointment $record): string => "إعادة جدولة الحجز {$record->booking_code}")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('حفظ الموعد الجديد')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (Appointment $record): array {
                $hasDoctor = in_array($record->type, [AppointmentType::Clinic, AppointmentType::Prosthetic], true);

                return [
                    DatePicker::make('appointment_date')
                        ->label('التاريخ الجديد')
                        ->default($record->appointment_date?->toDateString() ?? now('Africa/Cairo')->toDateString())
                        ->minDate(now('Africa/Cairo')->toDateString())
                        ->maxDate(now('Africa/Cairo')->addDays(max(1, Setting::getInt('booking_max_days_ahead', 30)))->toDateString())
                        ->required()
                        ->live(),

                    Select::make('doctor_id')
                        ->label('الطبيب')
                        ->options(function (): array {
                            $allowed = auth()->user()?->allowedSpecialtyIds();

                            return Doctor::query()
                                ->where('is_available', true)
                                ->when($allowed !== null, fn ($q) => $q->whereIn('specialty_id', empty($allowed) ? [0] : $allowed))
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        })
                        ->default($record->doctor_id)
                        ->searchable()
                        ->visible($hasDoctor)
                        ->live(),

                    Select::make('slot_time')
                        ->label('الوقت (اختياري للحضور المباشر)')
                        ->options(function (Get $get) use ($record): array {
                            $doctorId = $get('doctor_id') ?? $record->doctor_id;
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
                        })
                        ->searchable()
                        ->visible($hasDoctor),

                    TextInput::make('reason')
                        ->label('سبب إعادة الجدولة')
                        ->required()
                        ->maxLength(255),
                ];
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $doctor = filled($data['doctor_id'] ?? null)
                    ? Doctor::query()->find($data['doctor_id'])
                    : null;

                try {
                    app(BookingService::class)->rescheduleAppointment(
                        $record,
                        $data['appointment_date'],
                        $data['slot_time'] ?? null,
                        $doctor,
                        $data['reason'],
                        auth()->user(),
                    );
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title($e->getMessage() ?: 'تعذر إعادة جدولة الموعد')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم تعديل موعد الحجز بنجاح')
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
                        ->label('مبلغ الاسترداد الإجباري (كامل المبلغ المدفوع)')
                        ->content(fn (): HtmlString => new HtmlString(
                            '<span class="font-bold text-danger-600">' . e(Money::format($record->paid_piasters)) . '</span>'
                        ));
                    $fields[] = Select::make('refund_method')
                        ->label('طريقة الاسترداد')
                        ->options(PaymentMethod::class)
                        ->default(PaymentMethod::Cash->value)
                        ->live()
                        ->required();
                    $fields[] = TextInput::make('refund_reference')
                        ->label('رقم عملية الاسترداد')
                        ->visible(fn (Get $get): bool => filled($get('refund_method'))
                            && (($get('refund_method') instanceof PaymentMethod ? $get('refund_method')->value : $get('refund_method')) !== PaymentMethod::Cash->value))
                        ->required(fn (Get $get): bool => filled($get('refund_method'))
                            && (($get('refund_method') instanceof PaymentMethod ? $get('refund_method')->value : $get('refund_method')) !== PaymentMethod::Cash->value));
                }

                return $fields;
            })
            ->action(function (Appointment $record, array $data, Action $action): void {
                $reason = $data['reason_preset'] === 'other'
                    ? (string) ($data['reason_custom'] ?? '')
                    : (string) ($data['reason_preset'] ?? '');

                $refundPiasters = $record->paid_piasters > 0
                    ? $record->paid_piasters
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
}
