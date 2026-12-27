<?php

namespace App\Services;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ItemType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceType;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Patient;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Models\StaffEarning;
use App\Models\User;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;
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
        protected CommissionCalculator $calculator,
        protected AppointmentLifecycleService $lifecycle,
        protected AppointmentNotifier $notifier,
    ) {}

    /**
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     * @param  array<int, array{service_id?: int|string|null, quantity?: int|string|null}>  $serviceLines
     */
    public function createClinic(
        ?Doctor $doctor,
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
        array $serviceLines = [],
        ?Specialty $specialty = null,
    ): Appointment {
        [$normalizedPhone, $cleanName, $patient] = $this->resolvePatient($patientName, $patientPhone);
        $resolvedLines = $this->resolveServiceLines($serviceLines, $source === AppointmentSource::Walkin && $staff !== null);
        $isWalkin = $source === AppointmentSource::Walkin;

        if ($doctor === null && ! $isWalkin) {
            throw ValidationException::withMessages([
                'doctor_id' => 'اختر الطبيب.',
            ]);
        }

        if ($doctor === null && $resolvedLines === []) {
            throw ValidationException::withMessages([
                'service_lines' => 'اختر خدمة واحدة على الأقل.',
            ]);
        }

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
                $resolvedLines,
                $specialty,
                $isWalkin,
            ): Appointment {
                /** @var ?Doctor $lockedDoctor */
                $lockedDoctor = $doctor
                    ? Doctor::query()->with('specialty')->whereKey($doctor->id)->lockForUpdate()->firstOrFail()
                    : null;

                if ($lockedDoctor !== null && filled($slotTime)) {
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
                    $effectiveSlot = $this->lifecycle->resolveWalkinSlot($lockedDoctor, $date, $slotTime);
                }

                $subtotal = $resolvedLines !== []
                    ? $this->sumServiceLines($resolvedLines)
                    : (int) ($lockedDoctor?->fee_piasters ?? 0);

                if ($isWalkin && $resolvedLines === [] && $subtotal <= 0) {
                    throw ValidationException::withMessages([
                        'service_lines' => 'اختر خدمة واحدة على الأقل لإتمام الحجز.',
                    ]);
                }

                $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));

                $suppliesFromItems = $resolvedLines !== [] ? $this->sumSuppliesServiceLines($resolvedLines) : 0;
                $commissionableSubtotal = max(0, $subtotal - $suppliesFromItems);

                $commissionPercent = 0;
                $fixedFeePiasters = $lockedDoctor?->effectiveFixedFeePiasters();
                $effectiveSpecialty = $lockedDoctor?->specialty ?? $specialty;

                if ($lockedDoctor === null || $commissionableSubtotal === 0) {
                    $split = [
                        'doctor' => 0,
                        'center' => $subtotal,
                    ];
                } elseif ($fixedFeePiasters !== null) {
                    $doctorShare = min($commissionableSubtotal, $fixedFeePiasters);
                    $split = [
                        'doctor' => $doctorShare,
                        'center' => max(0, $subtotal - $doctorShare),
                    ];
                } else {
                    $commissionPercent = $lockedDoctor->effectiveCommissionPercent();
                    if ($commissionPercent === null && $effectiveSpecialty && (
                        $effectiveSpecialty->slug === 'emergency'
                        || str_contains($effectiveSpecialty->name, 'طوارئ')
                    )) {
                        $commissionPercent = DentalLabService::EMERGENCY_DOCTOR_COMMISSION_PERCENT;
                    }
                    $commissionPercent ??= 0;

                    $commissionSplit = $this->calculator->split($commissionableSubtotal, $commissionPercent);
                    $split = [
                        'doctor' => $commissionSplit['doctor'],
                        'center' => max(0, $subtotal - $commissionSplit['doctor']),
                    ];
                }

                $appointment = Appointment::query()->create([
                    'booking_code' => $this->generateUniqueBookingCode(),
                    'type' => AppointmentType::Clinic,
                    'source' => $source,
                    'status' => $isWalkin ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                    'patient_id' => $patient->id,
                    'patient_name' => $cleanName,
                    'patient_phone' => $normalizedPhone,
                    'doctor_id' => $lockedDoctor?->id,
                    'appointment_date' => $date,
                    'slot_time' => $effectiveSlot,
                    'queue_number' => $this->lifecycle->nextQueueNumber($date, $lockedDoctor, AppointmentType::Clinic),
                    'subtotal_piasters' => $subtotal,
                    'home_visit_fee_piasters' => 0,
                    'total_piasters' => $subtotal,
                    'consultation_fee_piasters' => $commissionableSubtotal,
                    'consultation_commission_percent' => $commissionPercent > 0 ? $commissionPercent : null,
                    'consultation_doctor_share_piasters' => $split['doctor'],
                    'consultation_center_share_piasters' => $split['center'],
                    'supplies_cost_piasters' => $suppliesFromItems,
                    'doctor_commission_percent' => $commissionPercent > 0 ? $commissionPercent : null,
                    'doctor_share_piasters' => $split['doctor'],
                    'center_share_piasters' => $split['center'],
                    'paid_piasters' => 0,
                    'payment_status' => PaymentStatus::Unpaid,
                    'preferred_payment_method' => $preferredPaymentMethod?->value,
                    'payment_reference_note' => filled($paymentReferenceNote) ? trim($paymentReferenceNote) : null,
                    'pending_expires_at' => $isWalkin ? null : now()->addHours($holdHours),
                    'confirmed_at' => $isWalkin ? now() : null,
                    'confirmed_by' => $isWalkin ? $staff?->id : null,
                    'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                ]);

                if ($resolvedLines !== []) {
                    $this->persistServiceItems($appointment, $resolvedLines, ItemType::Consultation);
                } else {
                    $appointment->items()->create([
                        'service_id' => null,
                        'item_type' => ItemType::Consultation,
                        'item_name_snapshot' => "كشف {$lockedDoctor?->name}",
                        'unit_price_piasters' => $subtotal,
                        'quantity' => 1,
                        'line_total_piasters' => $subtotal,
                    ]);
                }

                if ($isWalkin && $staff && $initialPayment) {
                    $this->lifecycle->applyPaymentChoice($appointment, $initialPayment, $staff);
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
            $this->notifier->notifyStaffOfNewWebsiteBooking($appointment);
        }

        return $appointment;
    }

    /**
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     * @param  array<int, array{service_id?: int|string|null, quantity?: int|string|null}>  $serviceLines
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
        bool $explicitZeroCost = false,
        ?string $zeroCostReason = null,
        ?Employee $nurse = null,
        int $nurseFeePiasters = 0,
        array $serviceLines = [],
    ): Appointment {
        [$normalizedPhone, $cleanName, $patient] = $this->resolvePatient($patientName, $patientPhone);
        $resolvedLines = $this->resolveServiceLines($serviceLines, $source === AppointmentSource::Walkin && $staff !== null);

        if ($resolvedLines !== []) {
            $prostheticPricePiasters = $this->sumServiceLines($resolvedLines);
            if (blank($prostheticDescription)) {
                $prostheticDescription = collect($resolvedLines)
                    ->map(fn (array $line): string => $line['service']->name)
                    ->implode(' + ');
            }
        }

        if ($prostheticPricePiasters <= 0) {
            throw ValidationException::withMessages([
                'prosthetic_price' => 'اختر خدمة واحدة على الأقل أو حدد ثمن التركيبة للمريض.',
            ]);
        }

        if ($prostheticCostPiasters < 0 || $nurseFeePiasters < 0) {
            throw ValidationException::withMessages([
                'prosthetic_cost' => 'المبالغ يجب أن تكون صفر أو أكبر.',
            ]);
        }

        if ($prostheticCostPiasters + $nurseFeePiasters > $prostheticPricePiasters) {
            throw ValidationException::withMessages([
                'prosthetic_cost' => 'مجموع تكلفة الشركة وأجر الممرضة لا يمكن أن يكون أكبر من ثمن التركيبة للمريض.',
            ]);
        }

        if ($prostheticCostPiasters > 0 && ! $dentalLab) {
            throw ValidationException::withMessages([
                'dental_lab_id' => 'اختر شركة التركيبات.',
            ]);
        }

        if ($nurseFeePiasters > 0 && ! $nurse) {
            throw ValidationException::withMessages([
                'nurse_id' => 'اختر الممرضة عند تحديد أجر التمريض.',
            ]);
        }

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
                $explicitZeroCost,
                $zeroCostReason,
                $nurse,
                $nurseFeePiasters,
                $resolvedLines,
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
                    $effectiveSlot = $this->lifecycle->resolveWalkinSlot($lockedDoctor, $date);
                }

                $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));
                $desc = filled($prostheticDescription) ? trim($prostheticDescription) : 'تركيبة أسنان';

                $suppliesFromItems = $resolvedLines !== [] ? $this->sumSuppliesServiceLines($resolvedLines) : 0;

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
                    'queue_number' => $this->lifecycle->nextQueueNumber($date, $lockedDoctor, AppointmentType::Prosthetic),
                    'subtotal_piasters' => $prostheticPricePiasters,
                    'home_visit_fee_piasters' => 0,
                    'total_piasters' => $prostheticPricePiasters,
                    'supplies_cost_piasters' => $suppliesFromItems,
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

                if ($resolvedLines !== []) {
                    $this->persistServiceItems($appointment, $resolvedLines, ItemType::Prosthetic);
                } else {
                    $appointment->items()->create([
                        'service_id' => null,
                        'item_type' => ItemType::Prosthetic,
                        'item_name_snapshot' => $desc,
                        'unit_price_piasters' => $prostheticPricePiasters,
                        'quantity' => 1,
                        'line_total_piasters' => $prostheticPricePiasters,
                    ]);
                }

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
                        $explicitZeroCost,
                        $zeroCostReason,
                        $nurse,
                        $nurseFeePiasters,
                    );
                }

                if ($isWalkin && $staff && $initialPayment) {
                    $this->lifecycle->applyPaymentChoice($appointment->fresh(), $initialPayment, $staff);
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
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     * @param  array<int, array{service_id?: int|string|null, quantity?: int|string|null}>  $serviceLines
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
        ?Employee $nurse = null,
        int $nurseFeePiasters = 0,
        array $serviceLines = [],
    ): Appointment {
        [$normalizedPhone, $cleanName, $patient] = $this->resolvePatient($patientName, $patientPhone);
        $resolvedLines = $this->resolveServiceLines($serviceLines, $source === AppointmentSource::Walkin && $staff !== null);

        if ($resolvedLines !== []) {
            $totalPricePiasters = $this->sumServiceLines($resolvedLines);
            if (blank($emergencyDescription)) {
                $emergencyDescription = collect($resolvedLines)
                    ->map(fn (array $line): string => $line['service']->name)
                    ->implode(' + ');
            }
        }

        if ($totalPricePiasters <= 0) {
            throw ValidationException::withMessages([
                'emergency_price' => 'اختر خدمة واحدة على الأقل أو حدد إجمالي المبلغ.',
            ]);
        }

        if ($suppliesCostPiasters < 0 || $nurseFeePiasters < 0 || ($suppliesCostPiasters + $nurseFeePiasters) > $totalPricePiasters) {
            throw ValidationException::withMessages([
                'supplies_cost' => 'مجموع المستلزمات وأجر الممرضة لا يمكن أن يكون أكبر من إجمالي السعر.',
            ]);
        }

        if ($nurseFeePiasters > 0 && ! $nurse) {
            throw ValidationException::withMessages([
                'nurse_id' => 'اختر الممرضة عند تحديد أجر التمريض.',
            ]);
        }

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
            $nurse,
            $nurseFeePiasters,
            $resolvedLines,
        ): Appointment {
            $lockedDoctor = $doctor
                ? Doctor::query()->with('specialty')->whereKey($doctor->id)->lockForUpdate()->firstOrFail()
                : null;

            $effectiveSlot = $this->lifecycle->resolveWalkinSlot($lockedDoctor, $date, $slotTime);
            $suppliesFromItems = $resolvedLines !== [] ? $this->sumSuppliesServiceLines($resolvedLines) : 0;
            $split = $this->calculator->calculateEmergency(
                $totalPricePiasters,
                $suppliesCostPiasters,
                $nurseFeePiasters,
                $lockedDoctor !== null,
                $lockedDoctor?->effectiveCommissionPercent(),
                $lockedDoctor?->effectiveFixedFeePiasters(),
                $suppliesFromItems,
            );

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
                'nurse_id' => $nurseFeePiasters > 0 ? $nurse?->id : null,
                'appointment_date' => $date,
                'slot_time' => $effectiveSlot,
                'queue_number' => $this->lifecycle->nextQueueNumber($date, $lockedDoctor, AppointmentType::Emergency),
                'subtotal_piasters' => $totalPricePiasters,
                'home_visit_fee_piasters' => 0,
                'total_piasters' => $totalPricePiasters,
                'consultation_fee_piasters' => 0,
                'consultation_commission_percent' => null,
                'consultation_doctor_share_piasters' => 0,
                'consultation_center_share_piasters' => 0,
                'supplies_cost_piasters' => min($totalPricePiasters, $suppliesCostPiasters + $suppliesFromItems),
                'nurse_fee_piasters' => $nurseFeePiasters,
                'doctor_commission_percent' => $split['percent'],
                'doctor_share_piasters' => $split['doctor'],
                'center_share_piasters' => $split['center'],
                'paid_piasters' => 0,
                'payment_status' => PaymentStatus::Unpaid,
                'preferred_payment_method' => $preferredPaymentMethod?->value,
                'payment_reference_note' => filled($paymentReferenceNote) ? trim($paymentReferenceNote) : null,
                'pending_expires_at' => $isWalkin ? null : now()->addHours($holdHours),
                'confirmed_at' => $isWalkin ? now() : null,
                'confirmed_by' => $isWalkin ? $staff?->id : null,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ]);

            if ($resolvedLines !== []) {
                $this->persistServiceItems($appointment, $resolvedLines, ItemType::Emergency);
            } else {
                $appointment->items()->create([
                    'service_id' => null,
                    'item_type' => ItemType::Emergency,
                    'item_name_snapshot' => $desc,
                    'unit_price_piasters' => $totalPricePiasters,
                    'quantity' => 1,
                    'line_total_piasters' => $totalPricePiasters,
                ]);
            }

            if ($nurse && $nurseFeePiasters > 0) {
                StaffEarning::query()->create([
                    'appointment_id' => $appointment->id,
                    'employee_id' => $nurse->id,
                    'amount_piasters' => $nurseFeePiasters,
                    'description' => $desc,
                    'recorded_by' => $staff?->id,
                    'earned_at' => now(),
                ]);
            }

            if ($suppliesCostPiasters > 0) {
                $this->dentalLabService->syncSuppliesExpense($appointment, $suppliesCostPiasters, $staff);
            }

            if ($isWalkin && $staff && $initialPayment) {
                $this->lifecycle->applyPaymentChoice($appointment, $initialPayment, $staff);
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
                    'doctor_share_piasters' => $split['doctor'],
                    'center_share_piasters' => $split['center'],
                ])
                ->log('created_emergency_appointment');

            return $appointment->fresh(['doctor', 'items', 'payments']);
        });
    }

    /**
     * @param  array<int, int|string>  $serviceIds
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}|null  $initialPayment
     * @param  array<int, array{service_id?: int|string|null, quantity?: int|string|null}>  $serviceLines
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
        array $serviceLines = [],
        ?Doctor $doctor = null,
    ): Appointment {
        if (! in_array($type, [AppointmentType::Lab, AppointmentType::Home], true)) {
            throw ValidationException::withMessages([
                'type' => 'نوع الحجز غير صحيح.',
            ]);
        }

        [$normalizedPhone, $cleanName, $patient] = $this->resolvePatient($patientName, $patientPhone);

        $cleanAddress = $address !== null ? trim($address) : null;
        if ($type === AppointmentType::Home && blank($cleanAddress)) {
            throw ValidationException::withMessages([
                'address' => 'اكتب العنوان بالتفصيل للسحب المنزلي.',
            ]);
        }

        $resolvedLines = $this->resolveServiceLines($serviceLines, $source === AppointmentSource::Walkin && $staff !== null);
        $services = $resolvedLines === [] && ! empty($serviceIds)
            ? Service::query()->whereIn('id', $serviceIds)->where('is_active', true)->get()
            : collect();

        $customPricePiasters = $initialPayment['custom_lab_price_piasters'] ?? 0;
        $customDescription = $initialPayment['custom_lab_description'] ?? null;

        if ($resolvedLines === [] && $services->isEmpty() && $customPricePiasters <= 0) {
            throw ValidationException::withMessages([
                'service_ids' => 'اختر خدمة واحدة على الأقل.',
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

        $appointment = DB::transaction(function () use (
            $type,
            $resolvedLines,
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
            $doctor,
        ): Appointment {
            /** @var ?Doctor $lockedDoctor */
            $lockedDoctor = $doctor
                ? Doctor::query()->with('specialty')->whereKey($doctor->id)->lockForUpdate()->firstOrFail()
                : null;

            $subtotal = match (true) {
                $resolvedLines !== [] => $this->sumServiceLines($resolvedLines),
                $services->isNotEmpty() => (int) $services->sum('price_piasters'),
                default => (int) $customPricePiasters,
            };
            $homeFee = $type === AppointmentType::Home
                ? max(0, Setting::getInt('home_visit_fee_piasters', 0))
                : 0;
            $total = $subtotal + $homeFee;
            $isWalkin = $source === AppointmentSource::Walkin;
            $effectiveSlot = filled($slotTime)
                ? substr(trim($slotTime), 0, 5)
                : Carbon::now(SlotService::TIMEZONE)->format('H:i');
            $holdHours = max(1, Setting::getInt('pending_hold_hours', 12));

            $suppliesFromItems = $resolvedLines !== []
                ? $this->sumSuppliesServiceLines($resolvedLines)
                : (int) $services->filter(fn (Service $s): bool => $s->isSuppliesService())->sum('price_piasters');

            $commissionable = max(0, $subtotal - $suppliesFromItems);
            $doctorPercent = null;
            $doctorShare = 0;
            $centerShare = $total;

            if ($lockedDoctor !== null && $commissionable > 0) {
                $fixedFee = $lockedDoctor->effectiveFixedFeePiasters();
                if ($fixedFee !== null) {
                    $doctorShare = min($commissionable, $fixedFee);
                    $centerShare = max(0, $total - $doctorShare);
                } else {
                    $doctorPercent = $lockedDoctor->effectiveCommissionPercent() ?? DentalLabService::LAB_DOCTOR_COMMISSION_PERCENT;
                    $split = $this->calculator->split($commissionable, $doctorPercent);
                    $doctorShare = $split['doctor'];
                    $centerShare = max(0, $total - $doctorShare);
                }
            }

            $appointment = Appointment::query()->create([
                'booking_code' => $this->generateUniqueBookingCode(),
                'type' => $type,
                'source' => $source,
                'status' => $isWalkin ? AppointmentStatus::Confirmed : AppointmentStatus::Pending,
                'patient_id' => $patient->id,
                'patient_name' => $cleanName,
                'patient_phone' => $normalizedPhone,
                'doctor_id' => $lockedDoctor?->id,
                'lab_mode' => $lockedDoctor ? 'internal' : null,
                'address' => $type === AppointmentType::Home ? $cleanAddress : null,
                'appointment_date' => $date,
                'slot_time' => $effectiveSlot,
                'queue_number' => $this->lifecycle->nextQueueNumber($date, $lockedDoctor, $type),
                'subtotal_piasters' => $subtotal,
                'home_visit_fee_piasters' => $homeFee,
                'total_piasters' => $total,
                'supplies_cost_piasters' => $suppliesFromItems,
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

            if ($resolvedLines !== []) {
                $this->persistServiceItems($appointment, $resolvedLines);
            } elseif ($services->isNotEmpty()) {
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
                $this->lifecycle->applyPaymentChoice($appointment, $initialPayment, $staff);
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

            return $appointment->fresh(['doctor', 'items', 'payments']);
        });

        if ($source === AppointmentSource::Website) {
            $this->notifier->notifyStaffOfNewWebsiteBooking($appointment);
        }

        return $appointment;
    }

    public function confirmAppointment(
        Appointment $appointment,
        string $paymentChoice,
        ?int $amountPiasters,
        ?PaymentMethod $method,
        ?string $reference,
        ?string $note,
        User $by,
    ): ?Appointment {
        return $this->lifecycle->confirmAppointment(
            $appointment,
            $paymentChoice,
            $amountPiasters,
            $method,
            $reference,
            $note,
            $by,
        );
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
        return $this->lifecycle->markVisited(
            $appointment,
            $payRemaining,
            $method,
            $reference,
            $note,
            $unpaidReason,
            $by,
        );
    }

    public function cancelAppointment(
        Appointment $appointment,
        string $reason,
        ?int $refundAmountPiasters,
        ?PaymentMethod $refundMethod,
        ?string $refundReference,
        User $by,
    ): Appointment {
        return $this->lifecycle->cancelAppointment(
            $appointment,
            $reason,
            $refundAmountPiasters,
            $refundMethod,
            $refundReference,
            $by,
        );
    }

    public function rescheduleAppointment(
        Appointment $appointment,
        string $newDate,
        ?string $newSlotTime,
        ?Doctor $newDoctor,
        string $reason,
        User $by,
    ): Appointment {
        return $this->lifecycle->rescheduleAppointment(
            $appointment,
            $newDate,
            $newSlotTime,
            $newDoctor,
            $reason,
            $by,
        );
    }

    public function whatsappText(Appointment $appointment): string
    {
        return $this->notifier->whatsappText($appointment);
    }

    public function whatsappUrl(Appointment $appointment): string
    {
        return $this->notifier->whatsappUrl($appointment);
    }

    public function reminderWhatsappUrl(Appointment $appointment): string
    {
        return $this->notifier->reminderWhatsappUrl($appointment);
    }

    /**
     * @return array{0: string, 1: string, 2: Patient}
     */
    protected function resolvePatient(string $patientName, string $patientPhone): array
    {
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

        return [$normalizedPhone, $cleanName, $patient];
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

    /**
     * @param  array<int, array{service_id?: int|string|null, quantity?: int|string|null, unit_price_piasters?: int|string|null}>  $serviceLines
     * @return array<int, array{service: Service, quantity: int, unit_price_piasters: int, line_total_piasters: int}>
     */
    protected function resolveServiceLines(array $serviceLines, bool $allowCustomLinePrices = false): array
    {
        $normalized = [];
        foreach ($serviceLines as $line) {
            $sid = $line['service_id'] ?? null;
            if (! filled($sid)) {
                continue;
            }
            $qty = max(1, min(99, (int) ($line['quantity'] ?? 1)));
            $customPrice = $allowCustomLinePrices && array_key_exists('unit_price_piasters', $line) && $line['unit_price_piasters'] !== null && $line['unit_price_piasters'] !== ''
                ? max(0, (int) $line['unit_price_piasters'])
                : null;
            $normalized[] = [
                'service_id' => (int) $sid,
                'quantity' => $qty,
                'unit_price_piasters' => $customPrice,
            ];
        }

        if ($normalized === []) {
            return [];
        }

        $services = Service::query()
            ->with('specialty:id,name,slug')
            ->whereIn('id', array_values(array_unique(array_column($normalized, 'service_id'))))
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $resolved = [];
        foreach ($normalized as $row) {
            $service = $services->get($row['service_id']);
            if (! $service) {
                continue;
            }
            $unitPrice = $row['unit_price_piasters'] ?? (int) $service->price_piasters;
            $resolved[] = [
                'service' => $service,
                'quantity' => $row['quantity'],
                'unit_price_piasters' => $unitPrice,
                'line_total_piasters' => $unitPrice * $row['quantity'],
                'is_supplies' => $service->isSuppliesService(),
            ];
        }

        return $resolved;
    }

    /**
     * @param  array<int, array{service: Service, quantity: int, unit_price_piasters: int, line_total_piasters: int, is_supplies?: bool}>  $resolvedLines
     */
    protected function sumServiceLines(array $resolvedLines): int
    {
        return (int) array_sum(array_column($resolvedLines, 'line_total_piasters'));
    }

    /**
     * @param  array<int, array{service: Service, quantity: int, unit_price_piasters: int, line_total_piasters: int, is_supplies?: bool}>  $resolvedLines
     */
    protected function sumSuppliesServiceLines(array $resolvedLines): int
    {
        return (int) collect($resolvedLines)
            ->filter(fn (array $line): bool => (bool) ($line['is_supplies'] ?? false))
            ->sum('line_total_piasters');
    }

    /**
     * @param  array<int, array{service: Service, quantity: int, unit_price_piasters: int, line_total_piasters: int, is_supplies?: bool}>  $resolvedLines
     */
    protected function persistServiceItems(Appointment $appointment, array $resolvedLines, ?ItemType $defaultItemType = null): void
    {
        foreach ($resolvedLines as $line) {
            /** @var Service $service */
            $service = $line['service'];
            $isSupplies = (bool) ($line['is_supplies'] ?? false);
            $itemType = $isSupplies
                ? ItemType::Supplies
                : ($defaultItemType ?? ($service->type === ServiceType::Package ? ItemType::Package : ItemType::Lab));

            $appointment->items()->create([
                'service_id' => $service->id,
                'item_type' => $itemType,
                'is_supplies' => $isSupplies,
                'item_name_snapshot' => $service->name,
                'unit_price_piasters' => $line['unit_price_piasters'],
                'quantity' => $line['quantity'],
                'line_total_piasters' => $line['line_total_piasters'],
            ]);
        }
    }
}
