<?php

namespace App\Services;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ItemType;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceType;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use App\Support\SlotFormatter;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingService
{
    public function __construct(
        protected SlotService $slotService,
        protected PaymentService $paymentService,
        protected DentalLabService $dentalLabService,
    ) {}

    /**
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     */
    public function createClinic(
        Doctor $doctor,
        string $date,
        ?string $slotTime,
        string $patientName,
        string $patientPhone,
        AppointmentSource $source = AppointmentSource::Website,
        ?string $notes = null,
        ?array $initialPayment = null,
        ?User $staff = null,
        ?PaymentMethod $preferredPaymentMethod = null,
        ?string $paymentReferenceNote = null,
    ): Appointment {
        $normalizedPhone = PhoneNormalizer::normalize($patientPhone);
        if (! PhoneNormalizer::isValidEgyptianMobile($normalizedPhone)) {
            throw ValidationException::withMessages([
                'patient_phone' => 'رقم الموبايل غير صحيح (يجب أن يبدأ بـ 010 أو 011 أو 012 أو 015 ومكون من 11 رقم).',
            ]);
        }

        $cleanName = Str::limit(trim($patientName), 120, '');
        if ($cleanName === '') {
            throw ValidationException::withMessages([
                'patient_name' => 'اكتب اسم المريض.',
            ]);
        }

        $patient = Patient::query()->firstOrCreate(
            ['phone' => $normalizedPhone],
            ['name' => $cleanName],
        );

        try {
            $appointment = DB::transaction(function () use (
                $doctor,
                $date,
                $slotTime,
                $cleanName,
                $normalizedPhone,
                $patient,
                $source,
                $notes,
                $initialPayment,
                $staff,
                $preferredPaymentMethod,
                $paymentReferenceNote,
            ): Appointment {
                /** @var Doctor $lockedDoctor */
                $lockedDoctor = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();

                $isWalkin = $source === AppointmentSource::Walkin;
                if (filled($slotTime)) {
                    $slots = $this->slotService->availableSlots($lockedDoctor, $date);
                    $matched = $slots->firstWhere('value', $slotTime);

                    if (! $matched || $matched['taken']) {
                        throw ValidationException::withMessages([
                            'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
                        ]);
                    }
                    $effectiveSlot = $slotTime;
                } else {
                    if (! $isWalkin) {
                        throw ValidationException::withMessages([
                            'slot_time' => 'اختر ميعاد الكشف.',
                        ]);
                    }
                    $effectiveSlot = $this->resolveWalkinSlot($lockedDoctor, $date);
                }

                $subtotal = $lockedDoctor->fee_piasters;
                $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));

                $lockedDoctor->loadMissing('specialty');
                $commissionPercent = $lockedDoctor->effectiveCommissionPercent();
                if ($commissionPercent === null && $lockedDoctor->specialty && (
                    $lockedDoctor->specialty->slug === 'emergency'
                    || str_contains($lockedDoctor->specialty->name, 'طوارئ')
                )) {
                    $commissionPercent = 50;
                }
                $commissionPercent ??= 0;
                $doctorShare = $commissionPercent > 0
                    ? intdiv(($subtotal * $commissionPercent) + 50, 100)
                    : 0;
                $centerShare = $subtotal - $doctorShare;

                $appointment = Appointment::query()->create([
                    'booking_code' => $this->generateUniqueBookingCode(),
                    'type' => AppointmentType::Clinic,
                    'source' => $source,
                    'status' => $isWalkin ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                    'patient_id' => $patient->id,
                    'patient_name' => $cleanName,
                    'patient_phone' => $normalizedPhone,
                    'doctor_id' => $lockedDoctor->id,
                    'appointment_date' => $date,
                    'slot_time' => $effectiveSlot,
                    'queue_number' => $this->nextQueueNumber($date, $lockedDoctor, AppointmentType::Clinic),
                    'subtotal_piasters' => $subtotal,
                    'home_visit_fee_piasters' => 0,
                    'total_piasters' => $subtotal,
                    'consultation_fee_piasters' => $subtotal,
                    'consultation_commission_percent' => $commissionPercent > 0 ? $commissionPercent : null,
                    'consultation_doctor_share_piasters' => $doctorShare,
                    'consultation_center_share_piasters' => $centerShare,
                    'doctor_commission_percent' => $commissionPercent > 0 ? $commissionPercent : null,
                    'doctor_share_piasters' => $doctorShare,
                    'center_share_piasters' => $centerShare,
                    'paid_piasters' => 0,
                    'payment_status' => PaymentStatus::Unpaid,
                    'preferred_payment_method' => $preferredPaymentMethod?->value,
                    'payment_reference_note' => filled($paymentReferenceNote) ? trim($paymentReferenceNote) : null,
                    'pending_expires_at' => $isWalkin ? null : now()->addHours($holdHours),
                    'confirmed_at' => $isWalkin ? now() : null,
                    'confirmed_by' => $isWalkin ? $staff?->id : null,
                    'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                ]);

                $appointment->items()->create([
                    'service_id' => null,
                    'item_type' => ItemType::Consultation,
                    'item_name_snapshot' => "كشف {$lockedDoctor->name}",
                    'unit_price_piasters' => $subtotal,
                    'quantity' => 1,
                    'line_total_piasters' => $subtotal,
                ]);

                if ($isWalkin && $staff && $initialPayment) {
                    $this->applyPaymentChoice($appointment, $initialPayment, $staff);
                }

                activity()
                    ->performedOn($appointment)
                    ->causedBy($staff)
                    ->withProperties([
                        'booking_code' => $appointment->booking_code,
                        'type' => AppointmentType::Clinic->value,
                        'source' => $source->value,
                        'total_piasters' => $appointment->total_piasters,
                    ])
                    ->log('created_appointment');

                return $appointment->fresh(['doctor', 'items', 'payments']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
            ]);
        }

        if ($source === AppointmentSource::Website) {
            $this->notifyStaffOfNewWebsiteBooking($appointment);
        }

        return $appointment;
    }

    /**
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     */
    public function createProsthetic(
        Doctor $doctor,
        string $date,
        ?string $slotTime,
        string $patientName,
        string $patientPhone,
        int $prostheticPricePiasters,
        ?DentalLab $dentalLab = null,
        int $prostheticCostPiasters = 0,
        ?string $prostheticDescription = null,
        AppointmentSource $source = AppointmentSource::Walkin,
        ?string $notes = null,
        ?array $initialPayment = null,
        ?User $staff = null,
        ?PaymentMethod $preferredPaymentMethod = null,
        ?string $paymentReferenceNote = null,
    ): Appointment {
        $normalizedPhone = PhoneNormalizer::normalize($patientPhone);
        if (! PhoneNormalizer::isValidEgyptianMobile($normalizedPhone)) {
            throw ValidationException::withMessages([
                'patient_phone' => 'رقم الموبايل غير صحيح (يجب أن يبدأ بـ 010 أو 011 أو 012 أو 015 ومكون من 11 رقم).',
            ]);
        }

        $cleanName = Str::limit(trim($patientName), 120, '');
        if ($cleanName === '') {
            throw ValidationException::withMessages([
                'patient_name' => 'اكتب اسم المريض.',
            ]);
        }

        if ($prostheticPricePiasters <= 0) {
            throw ValidationException::withMessages([
                'prosthetic_price' => 'حدد ثمن التركيبة للمريض.',
            ]);
        }

        if ($prostheticCostPiasters > $prostheticPricePiasters) {
            throw ValidationException::withMessages([
                'prosthetic_cost' => 'تكلفة الشركة لا يمكن أن تكون أكبر من ثمن التركيبة للمريض.',
            ]);
        }

        if ($prostheticCostPiasters > 0 && ! $dentalLab) {
            throw ValidationException::withMessages([
                'dental_lab_id' => 'اختر شركة التركيبات.',
            ]);
        }

        $patient = Patient::query()->firstOrCreate(
            ['phone' => $normalizedPhone],
            ['name' => $cleanName],
        );

        try {
            return DB::transaction(function () use (
                $doctor,
                $date,
                $slotTime,
                $cleanName,
                $normalizedPhone,
                $patient,
                $prostheticPricePiasters,
                $dentalLab,
                $prostheticCostPiasters,
                $prostheticDescription,
                $source,
                $notes,
                $initialPayment,
                $staff,
                $preferredPaymentMethod,
                $paymentReferenceNote,
            ): Appointment {
                /** @var Doctor $lockedDoctor */
                $lockedDoctor = Doctor::query()->whereKey($doctor->id)->lockForUpdate()->firstOrFail();

                $isWalkin = $source === AppointmentSource::Walkin;
                if (filled($slotTime)) {
                    $slots = $this->slotService->availableSlots($lockedDoctor, $date);
                    $matched = $slots->firstWhere('value', $slotTime);

                    if (! $matched || $matched['taken']) {
                        throw ValidationException::withMessages([
                            'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
                        ]);
                    }
                    $effectiveSlot = $slotTime;
                } else {
                    if (! $isWalkin) {
                        throw ValidationException::withMessages([
                            'slot_time' => 'اختر ميعاد الحجز.',
                        ]);
                    }
                    $effectiveSlot = $this->resolveWalkinSlot($lockedDoctor, $date);
                }

                $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));
                $desc = filled($prostheticDescription) ? trim($prostheticDescription) : 'تركيبة أسنان';

                $appointment = Appointment::query()->create([
                    'booking_code' => $this->generateUniqueBookingCode(),
                    'type' => AppointmentType::Prosthetic,
                    'source' => $source,
                    'status' => $isWalkin ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                    'patient_id' => $patient->id,
                    'patient_name' => $cleanName,
                    'patient_phone' => $normalizedPhone,
                    'doctor_id' => $lockedDoctor->id,
                    'appointment_date' => $date,
                    'slot_time' => $effectiveSlot,
                    'queue_number' => $this->nextQueueNumber($date, $lockedDoctor, AppointmentType::Prosthetic),
                    'subtotal_piasters' => $prostheticPricePiasters,
                    'home_visit_fee_piasters' => 0,
                    'total_piasters' => $prostheticPricePiasters,
                    'consultation_fee_piasters' => 0,
                    'consultation_commission_percent' => null,
                    'consultation_doctor_share_piasters' => 0,
                    'consultation_center_share_piasters' => 0,
                    'paid_piasters' => 0,
                    'payment_status' => PaymentStatus::Unpaid,
                    'preferred_payment_method' => $preferredPaymentMethod?->value,
                    'payment_reference_note' => filled($paymentReferenceNote) ? trim($paymentReferenceNote) : null,
                    'pending_expires_at' => $isWalkin ? null : now()->addHours($holdHours),
                    'confirmed_at' => $isWalkin ? now() : null,
                    'confirmed_by' => $isWalkin ? $staff?->id : null,
                    'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                ]);

                $appointment->items()->create([
                    'service_id' => null,
                    'item_type' => ItemType::Prosthetic,
                    'item_name_snapshot' => $desc,
                    'unit_price_piasters' => $prostheticPricePiasters,
                    'quantity' => 1,
                    'line_total_piasters' => $prostheticPricePiasters,
                ]);

                if ($staff) {
                    $this->dentalLabService->applyDentalSettlement(
                        $appointment,
                        $prostheticPricePiasters,
                        $dentalLab,
                        $prostheticCostPiasters,
                        $desc,
                        $staff,
                        0,
                        0,
                    );
                }

                if ($isWalkin && $staff && $initialPayment) {
                    $this->applyPaymentChoice($appointment->fresh(), $initialPayment, $staff);
                }

                return $appointment->fresh(['doctor', 'dentalLab', 'items', 'payments']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
            ]);
        }
    }

    /**
     * Create an emergency appointment where supplies cost is deducted first
     * and the remaining net profit is split 50/50 between doctor and center.
     *
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     */
    public function createEmergency(
        ?Doctor $doctor,
        string $date,
        ?string $slotTime,
        string $patientName,
        string $patientPhone,
        int $totalPricePiasters,
        int $suppliesCostPiasters = 0,
        ?string $emergencyDescription = null,
        AppointmentSource $source = AppointmentSource::Walkin,
        ?string $notes = null,
        ?array $initialPayment = null,
        ?User $staff = null,
        ?PaymentMethod $preferredPaymentMethod = null,
        ?string $paymentReferenceNote = null,
    ): Appointment {
        $normalizedPhone = PhoneNormalizer::normalize($patientPhone);
        if (! PhoneNormalizer::isValidEgyptianMobile($normalizedPhone)) {
            throw ValidationException::withMessages([
                'patient_phone' => 'رقم الموبايل غير صحيح (يجب أن يبدأ بـ 010 أو 011 أو 012 أو 015 ومكون من 11 رقم).',
            ]);
        }

        $cleanName = Str::limit(trim($patientName), 120, '');
        if ($cleanName === '') {
            throw ValidationException::withMessages([
                'patient_name' => 'اكتب اسم المريض.',
            ]);
        }

        if ($totalPricePiasters <= 0) {
            throw ValidationException::withMessages([
                'emergency_price' => 'حدد إجمالي المبلغ من المريض.',
            ]);
        }

        if ($suppliesCostPiasters < 0 || $suppliesCostPiasters > $totalPricePiasters) {
            throw ValidationException::withMessages([
                'supplies_cost' => 'مبلغ المستلزمات لا يمكن أن يكون أكبر من إجمالي السعر.',
            ]);
        }

        $patient = Patient::query()->firstOrCreate(
            ['phone' => $normalizedPhone],
            ['name' => $cleanName],
        );

        return DB::transaction(function () use (
            $doctor,
            $date,
            $slotTime,
            $cleanName,
            $normalizedPhone,
            $patient,
            $totalPricePiasters,
            $suppliesCostPiasters,
            $emergencyDescription,
            $source,
            $notes,
            $initialPayment,
            $staff,
            $preferredPaymentMethod,
            $paymentReferenceNote,
        ): Appointment {
            $lockedDoctor = $doctor
                ? Doctor::query()->with('specialty')->whereKey($doctor->id)->lockForUpdate()->firstOrFail()
                : null;

            $effectiveSlot = $this->resolveWalkinSlot($lockedDoctor, $date, $slotTime);

            $netProfit = max(0, $totalPricePiasters - $suppliesCostPiasters);
            $doctorPercent = $lockedDoctor ? 50 : null;
            $doctorShare = $lockedDoctor ? intdiv(($netProfit * 50) + 50, 100) : 0;
            $centerShare = $netProfit - $doctorShare;

            $isWalkin = $source === AppointmentSource::Walkin;
            $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));
            $desc = filled($emergencyDescription) ? trim($emergencyDescription) : 'خدمة طوارئ';

            $appointment = Appointment::query()->create([
                'booking_code' => $this->generateUniqueBookingCode(),
                'type' => AppointmentType::Emergency,
                'source' => $source,
                'status' => $isWalkin ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                'patient_id' => $patient->id,
                'patient_name' => $cleanName,
                'patient_phone' => $normalizedPhone,
                'doctor_id' => $lockedDoctor?->id,
                'appointment_date' => $date,
                'slot_time' => $effectiveSlot,
                'queue_number' => $this->nextQueueNumber($date, $lockedDoctor, AppointmentType::Emergency),
                'subtotal_piasters' => $totalPricePiasters,
                'home_visit_fee_piasters' => 0,
                'total_piasters' => $totalPricePiasters,
                'consultation_fee_piasters' => 0,
                'consultation_commission_percent' => null,
                'consultation_doctor_share_piasters' => 0,
                'consultation_center_share_piasters' => 0,
                'supplies_cost_piasters' => $suppliesCostPiasters,
                'doctor_commission_percent' => $doctorPercent,
                'doctor_share_piasters' => $doctorShare,
                'center_share_piasters' => $centerShare,
                'paid_piasters' => 0,
                'payment_status' => PaymentStatus::Unpaid,
                'preferred_payment_method' => $preferredPaymentMethod?->value,
                'payment_reference_note' => filled($paymentReferenceNote) ? trim($paymentReferenceNote) : null,
                'pending_expires_at' => $isWalkin ? null : now()->addHours($holdHours),
                'confirmed_at' => $isWalkin ? now() : null,
                'confirmed_by' => $isWalkin ? $staff?->id : null,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            $appointment->items()->create([
                'service_id' => null,
                'item_type' => ItemType::Emergency,
                'item_name_snapshot' => $desc,
                'unit_price_piasters' => $totalPricePiasters,
                'quantity' => 1,
                'line_total_piasters' => $totalPricePiasters,
            ]);

            if ($isWalkin && $staff && $initialPayment) {
                $this->applyPaymentChoice($appointment, $initialPayment, $staff);
            }

            activity()
                ->performedOn($appointment)
                ->causedBy($staff)
                ->withProperties([
                    'booking_code' => $appointment->booking_code,
                    'type' => AppointmentType::Emergency->value,
                    'source' => $source->value,
                    'total_piasters' => $totalPricePiasters,
                    'supplies_cost_piasters' => $suppliesCostPiasters,
                    'doctor_share_piasters' => $doctorShare,
                    'center_share_piasters' => $centerShare,
                ])
                ->log('created_emergency_appointment');

            return $appointment->fresh(['doctor', 'items', 'payments']);
        });
    }

    /**
     * @param  array<int, int|string>  $serviceIds
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     */
    public function createLab(
        AppointmentType $type,
        array $serviceIds,
        string $date,
        ?string $slotTime,
        string $patientName,
        string $patientPhone,
        ?string $address = null,
        AppointmentSource $source = AppointmentSource::Website,
        ?string $notes = null,
        ?array $initialPayment = null,
        ?User $staff = null,
        ?PaymentMethod $preferredPaymentMethod = null,
        ?string $paymentReferenceNote = null,
    ): Appointment {
        if (! in_array($type, [AppointmentType::Lab, AppointmentType::Home], true)) {
            throw ValidationException::withMessages([
                'type' => 'نوع الحجز غير صحيح.',
            ]);
        }

        $normalizedPhone = PhoneNormalizer::normalize($patientPhone);
        if (! PhoneNormalizer::isValidEgyptianMobile($normalizedPhone)) {
            throw ValidationException::withMessages([
                'patient_phone' => 'رقم الموبايل غير صحيح (يجب أن يبدأ بـ 010 أو 011 أو 012 أو 015 ومكون من 11 رقم).',
            ]);
        }

        $cleanName = Str::limit(trim($patientName), 120, '');
        if ($cleanName === '') {
            throw ValidationException::withMessages([
                'patient_name' => 'اكتب اسم المريض.',
            ]);
        }

        $cleanAddress = $address !== null ? trim($address) : null;
        if ($type === AppointmentType::Home && blank($cleanAddress)) {
            throw ValidationException::withMessages([
                'address' => 'اكتب العنوان بالتفصيل للسحب المنزلي.',
            ]);
        }

        $services = ! empty($serviceIds)
            ? Service::query()->whereIn('id', $serviceIds)->where('is_active', true)->get()
            : collect();

        $customPricePiasters = $initialPayment['custom_lab_price_piasters'] ?? 0;
        $customDescription = $initialPayment['custom_lab_description'] ?? null;

        if ($services->isEmpty() && $customPricePiasters <= 0) {
            throw ValidationException::withMessages([
                'service_ids' => 'اختر تحليل أو باقة واحدة على الأقل أو حدد ثمن التحليل.',
            ]);
        }

        $targetDate = Carbon::parse($date, SlotService::TIMEZONE)->startOfDay();
        $today = Carbon::now(SlotService::TIMEZONE)->startOfDay();
        $maxDaysAhead = max(1, Setting::getInt('booking_max_days_ahead', 30));

        if ($targetDate->lt($today) || $targetDate->gt($today->copy()->addDays($maxDaysAhead))) {
            throw ValidationException::withMessages([
                'appointment_date' => 'التاريخ المختار غير متاح.',
            ]);
        }

        $patient = Patient::query()->firstOrCreate(
            ['phone' => $normalizedPhone],
            ['name' => $cleanName],
        );

        $appointment = DB::transaction(function () use (
            $type,
            $services,
            $customPricePiasters,
            $customDescription,
            $date,
            $slotTime,
            $cleanName,
            $normalizedPhone,
            $cleanAddress,
            $patient,
            $source,
            $notes,
            $initialPayment,
            $staff,
            $preferredPaymentMethod,
            $paymentReferenceNote,
        ): Appointment {
            $subtotal = $services->isNotEmpty()
                ? (int) $services->sum('price_piasters')
                : (int) $customPricePiasters;
            $homeFee = $type === AppointmentType::Home
                ? max(0, Setting::getInt('home_visit_fee_piasters', 0))
                : 0;
            $total = $subtotal + $homeFee;
            $isWalkin = $source === AppointmentSource::Walkin;
            $effectiveSlot = filled($slotTime)
                ? substr(trim($slotTime), 0, 5)
                : Carbon::now(SlotService::TIMEZONE)->format('H:i');
            $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));

            $appointment = Appointment::query()->create([
                'booking_code' => $this->generateUniqueBookingCode(),
                'type' => $type,
                'source' => $source,
                'status' => $isWalkin ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                'patient_id' => $patient->id,
                'patient_name' => $cleanName,
                'patient_phone' => $normalizedPhone,
                'doctor_id' => null,
                'address' => $type === AppointmentType::Home ? $cleanAddress : null,
                'appointment_date' => $date,
                'slot_time' => $effectiveSlot,
                'queue_number' => $this->nextQueueNumber($date, null, $type),
                'subtotal_piasters' => $subtotal,
                'home_visit_fee_piasters' => $homeFee,
                'total_piasters' => $total,
                'paid_piasters' => 0,
                'payment_status' => PaymentStatus::Unpaid,
                'preferred_payment_method' => $preferredPaymentMethod?->value,
                'payment_reference_note' => filled($paymentReferenceNote) ? trim($paymentReferenceNote) : null,
                'pending_expires_at' => $isWalkin ? null : now()->addHours($holdHours),
                'confirmed_at' => $isWalkin ? now() : null,
                'confirmed_by' => $isWalkin ? $staff?->id : null,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            if ($services->isNotEmpty()) {
                foreach ($services as $service) {
                    $appointment->items()->create([
                        'service_id' => $service->id,
                        'item_type' => $service->type === ServiceType::Package ? ItemType::Package : ItemType::Lab,
                        'item_name_snapshot' => $service->name,
                        'unit_price_piasters' => $service->price_piasters,
                        'quantity' => 1,
                        'line_total_piasters' => $service->price_piasters,
                    ]);
                }
            } else {
                $appointment->items()->create([
                    'service_id' => null,
                    'item_type' => ItemType::Lab,
                    'item_name_snapshot' => filled($customDescription) ? trim($customDescription) : 'أشعة / تحليل طبي',
                    'unit_price_piasters' => $customPricePiasters,
                    'quantity' => 1,
                    'line_total_piasters' => $customPricePiasters,
                ]);
            }

            if ($isWalkin && $staff && $initialPayment) {
                $this->applyPaymentChoice($appointment, $initialPayment, $staff);
            }

            activity()
                ->performedOn($appointment)
                ->causedBy($staff)
                ->withProperties([
                    'booking_code' => $appointment->booking_code,
                    'type' => $type->value,
                    'source' => $source->value,
                    'total_piasters' => $appointment->total_piasters,
                ])
                ->log('created_appointment');

            return $appointment->fresh(['items', 'payments']);
        });

        if ($source === AppointmentSource::Website) {
            $this->notifyStaffOfNewWebsiteBooking($appointment);
        }

        return $appointment;
    }

    /**
     * Confirm a pending appointment with optional partial/full payment.
     * Returns null if the appointment is no longer pending (idempotent guard).
     */
    public function confirmAppointment(
        Appointment $appointment,
        string $paymentChoice,
        ?int $amountPiasters,
        ?PaymentMethod $method,
        ?string $reference,
        ?string $note,
        User $by,
    ): ?Appointment {
        if (! $by->can('appointments.confirm')) {
            throw new AuthorizationException('ليس لديك صلاحية تأكيد الحجوزات.');
        }

        return DB::transaction(function () use (
            $appointment,
            $paymentChoice,
            $amountPiasters,
            $method,
            $reference,
            $note,
            $by,
        ): ?Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Pending) {
                return null;
            }

            if ($locked->doctor_id !== null) {
                $conflictExists = Appointment::query()
                    ->where('id', '!=', $locked->id)
                    ->where('doctor_id', $locked->doctor_id)
                    ->whereDate('appointment_date', $locked->appointment_date->toDateString())
                    ->where('slot_time', $locked->slot_time)
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->exists();

                if ($conflictExists) {
                    throw ValidationException::withMessages([
                        'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
                    ]);
                }
            }

            $this->applyPaymentChoice($locked, [
                'choice' => $paymentChoice,
                'amount_piasters' => $amountPiasters,
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
            ], $by);

            $locked->refresh();

            $locked->forceFill([
                'status' => AppointmentStatus::Confirmed,
                'confirmed_at' => now(),
                'confirmed_by' => $by->id,
                'pending_expires_at' => null,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'payment_choice' => $paymentChoice,
                    'paid_piasters' => $locked->paid_piasters,
                    'total_piasters' => $locked->total_piasters,
                ])
                ->log('confirmed_appointment');

            return $locked->fresh(['doctor', 'items', 'payments']);
        });
    }

    public function markVisited(
        Appointment $appointment,
        bool $payRemaining,
        ?PaymentMethod $method,
        ?string $reference,
        ?string $note,
        ?string $unpaidReason,
        User $by,
    ): Appointment {
        if (! $by->can('appointments.visit')) {
            throw new AuthorizationException('ليس لديك صلاحية تسجيل الحضور.');
        }

        return DB::transaction(function () use (
            $appointment,
            $payRemaining,
            $method,
            $reference,
            $note,
            $unpaidReason,
            $by,
        ): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== AppointmentStatus::Confirmed) {
                throw ValidationException::withMessages([
                    'status' => 'الحجز اتغيّر بالفعل.',
                ]);
            }

            $remaining = max(0, $locked->total_piasters - $locked->paid_piasters);

            if ($remaining > 0) {
                if ($payRemaining) {
                    if (! $method) {
                        throw ValidationException::withMessages([
                            'method' => 'اختر طريقة الدفع.',
                        ]);
                    }
                    $this->paymentService->record(
                        $locked,
                        PaymentKind::Payment,
                        $remaining,
                        $method,
                        $reference,
                        $note,
                        $by,
                    );
                    $locked->refresh();
                } else {
                    if (! $by->can('appointments.allow_unpaid_visit')) {
                        throw new AuthorizationException('ليس لديك صلاحية السماح بالدخول بدون سداد كامل.');
                    }
                    if (blank($unpaidReason)) {
                        throw ValidationException::withMessages([
                            'unpaid_visit_reason' => 'اكتب سبب السماح بالدخول بدون سداد كامل.',
                        ]);
                    }
                    $locked->unpaid_visit_reason = trim($unpaidReason);
                }
            }

            $locked->forceFill([
                'status' => AppointmentStatus::Visited,
                'visited_at' => now(),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'paid_piasters' => $locked->paid_piasters,
                    'remaining_piasters' => max(0, $locked->total_piasters - $locked->paid_piasters),
                    'unpaid_visit_reason' => $locked->unpaid_visit_reason,
                ])
                ->log('visited_appointment');

            return $locked->fresh(['doctor', 'items', 'payments']);
        });
    }

    public function cancelAppointment(
        Appointment $appointment,
        string $reason,
        ?int $refundAmountPiasters,
        ?PaymentMethod $refundMethod,
        ?string $refundReference,
        User $by,
    ): Appointment {
        if (blank($reason)) {
            throw ValidationException::withMessages([
                'cancel_reason' => 'اكتب سبب الإلغاء.',
            ]);
        }

        return DB::transaction(function () use (
            $appointment,
            $reason,
            $refundAmountPiasters,
            $refundMethod,
            $refundReference,
            $by,
        ): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن إلغاء هذا الحجز في حالته الحالية.',
                ]);
            }

            if ($locked->paid_piasters > 0) {
                if (! $by->can('appointments.cancel_paid') || ! $by->can('payments.refund')) {
                    throw new AuthorizationException('ليس لديك صلاحية إلغاء حجز مدفوع أو تسجيل استرداد.');
                }

                $refund = $refundAmountPiasters ?? 0;
                if ($refund < 0 || $refund > $locked->paid_piasters) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'مبلغ الاسترداد غير صحيح.',
                    ]);
                }

                if ($refund > 0) {
                    if (! $refundMethod) {
                        throw ValidationException::withMessages([
                            'refund_method' => 'اختر طريقة الاسترداد.',
                        ]);
                    }

                    $this->paymentService->record(
                        $locked,
                        PaymentKind::Refund,
                        $refund,
                        $refundMethod,
                        $refundReference,
                        "استرداد عند إلغاء الحجز: {$reason}",
                        $by,
                    );
                }
            } elseif (! $by->can('appointments.cancel_unpaid')) {
                throw new AuthorizationException('ليس لديك صلاحية إلغاء الحجز.');
            }

            $this->dentalLabService->reverseAppointmentProstheticIfAny($locked, $by);

            $locked->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
                'cancel_reason' => trim($reason),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'cancel_reason' => trim($reason),
                    'refund_amount_piasters' => $refundAmountPiasters ?? 0,
                ])
                ->log('cancelled_appointment');

            return $locked->fresh(['doctor', 'items', 'payments']);
        });
    }

    public function whatsappText(Appointment $appointment): string
    {
        $appointment->loadMissing(['doctor', 'items']);

        $doctorOrService = $appointment->doctor
            ? "الطبيب: {$appointment->doctor->name}"
            : 'الخدمة: ' . ($appointment->items->pluck('item_name_snapshot')->implode('، ') ?: $appointment->type->getLabel());

        $dateAr = $appointment->appointment_date->locale('ar')->translatedFormat('l j F Y');
        $time12h = SlotFormatter::toArabic12h($appointment->slot_time);

        $remaining = max(0, $appointment->total_piasters - $appointment->paid_piasters);
        $moneyLine = $remaining === 0
            ? 'تم سداد المبلغ بالكامل'
            : sprintf(
                'الإجمالي: %s · المدفوع: %s · المتبقي: %s',
                Money::format($appointment->total_piasters),
                Money::format($appointment->paid_piasters),
                Money::format($remaining),
            );

        $address = Setting::getValue('address') ?: 'مركز البركة الطبي — فيصل';

        return implode("\n", [
            "أهلاً {$appointment->patient_name}،",
            'تم تأكيد حجزك في مركز البركة الطبي ✅',
            "كود الحجز: {$appointment->booking_code}",
            $doctorOrService,
            "الموعد: {$dateAr} الساعة {$time12h}",
            $moneyLine,
            "العنوان: {$address}",
        ]);
    }

    public function whatsappUrl(Appointment $appointment): string
    {
        $waPhone = PhoneNormalizer::toWhatsApp($appointment->patient_phone);
        $text = urlencode($this->whatsappText($appointment));

        return "https://wa.me/{$waPhone}?text={$text}";
    }

    /**
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}  $paymentData
     */
    protected function applyPaymentChoice(Appointment $appointment, array $paymentData, User $by): void
    {
        $choice = $paymentData['choice'] ?? 'unpaid';

        if ($choice === 'unpaid') {
            return;
        }

        $remaining = max(0, $appointment->total_piasters - $appointment->paid_piasters);

        if ($choice === 'full') {
            $amount = $remaining;
        } elseif ($choice === 'partial') {
            $amount = (int) ($paymentData['amount_piasters'] ?? 0);
            if ($amount <= 0 || $amount >= $remaining) {
                throw ValidationException::withMessages([
                    'amount' => $amount <= 0 ? 'يجب أن يكون مبلغ الدفعة الجزئية أكبر من صفر.' : 'للسداد الكامل اختر "دفع المبلغ بالكامل".',
                ]);
            }
        } else {
            throw ValidationException::withMessages([
                'payment_choice' => 'اختيار الدفع غير صحيح.',
            ]);
        }

        if ($amount <= 0) {
            return;
        }

        $method = $paymentData['method'] ?? null;
        if (! $method instanceof PaymentMethod) {
            throw ValidationException::withMessages([
                'method' => 'اختر طريقة الدفع.',
            ]);
        }

        $this->paymentService->record(
            $appointment,
            PaymentKind::Payment,
            $amount,
            $method,
            $paymentData['reference'] ?? null,
            $paymentData['note'] ?? null,
            $by,
        );
    }

    protected function nextQueueNumber(string $date, ?Doctor $doctor, AppointmentType $type): int
    {
        $specialtyId = $doctor?->specialty_id;

        $max = Appointment::query()
            ->whereDate('appointment_date', $date)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->when(
                $specialtyId !== null,
                fn ($q) => $q->whereHas('doctor', fn ($dq) => $dq->where('specialty_id', $specialtyId)),
                fn ($q) => $q->whereNull('doctor_id')->where('type', $type->value),
            )
            ->lockForUpdate()
            ->max('queue_number');

        return ((int) $max) + 1;
    }

    protected function resolveWalkinSlot(?Doctor $lockedDoctor, string $date, ?string $preferredSlot = null): string
    {
        $baseTime = filled($preferredSlot)
            ? substr(trim($preferredSlot), 0, 5)
            : Carbon::now(SlotService::TIMEZONE)->format('H:i');

        if (! $lockedDoctor) {
            return $baseTime;
        }

        $taken = Appointment::query()
            ->where('doctor_id', $lockedDoctor->id)
            ->whereDate('appointment_date', $date)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->pluck('slot_time')
            ->flip();

        $base = Carbon::createFromFormat('H:i', $baseTime);
        for ($offset = 0; $offset < 1440; $offset++) {
            $candidate = $base->copy()->addMinutes($offset)->format('H:i');
            if (! $taken->has($candidate)) {
                return $candidate;
            }
        }

        return $baseTime;
    }

    protected function generateUniqueBookingCode(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $code = 'BRK-' . str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            if (! Appointment::query()->where('booking_code', $code)->exists()) {
                return $code;
            }
        }

        return 'BRK-' . strtoupper(Str::random(6));
    }

    protected function notifyStaffOfNewWebsiteBooking(Appointment $appointment): void
    {
        try {
            $recipients = User::permission('appointments.view')
                ->get()
                ->filter(fn (User $staff): bool => $staff->canAccessAppointment($appointment));
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::make()
                ->title("حجز جديد من الموقع ({$appointment->booking_code})")
                ->body("{$appointment->patient_name} — {$appointment->patient_phone}")
                ->info()
                ->actions([
                    Action::make('view')
                        ->label('عرض الحجز')
                        ->url("/admin/appointments/{$appointment->id}"),
                ])
                ->sendToDatabase($recipients);
        } catch (\Throwable) {
            // Do not fail a patient booking if notification dispatch encounters an issue.
        }
    }
}
