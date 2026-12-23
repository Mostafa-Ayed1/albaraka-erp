<?php

namespace App\Services;

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentLifecycleService
{
    public function __construct(
        protected SlotService $slotService,
        protected PaymentService $paymentService,
        protected DentalLabService $dentalLabService,
    ) {}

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

            $refundApplied = 0;

            if ($locked->paid_piasters > 0) {
                if (! $by->can('appointments.cancel_paid') || ! $by->can('payments.refund')) {
                    throw new AuthorizationException('ليس لديك صلاحية إلغاء حجز مدفوع أو تسجيل استرداد.');
                }

                $refund = $refundAmountPiasters ?? $locked->paid_piasters;
                if ($refund !== $locked->paid_piasters) {
                    throw ValidationException::withMessages([
                        'refund_amount' => 'يجب استرداد كامل المبلغ المدفوع بالكامل عند إلغاء الحجز.',
                    ]);
                }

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
                    fromCancellation: true,
                );
                $refundApplied = $refund;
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
                    'refund_amount_piasters' => $refundApplied,
                ])
                ->log('cancelled_appointment');

            return $locked->fresh(['doctor', 'items', 'payments']);
        });
    }

    public function rescheduleAppointment(
        Appointment $appointment,
        string $newDate,
        ?string $newSlotTime,
        ?Doctor $newDoctor,
        string $reason,
        User $by,
    ): Appointment {
        if (! $by->can('appointments.update') && ! $by->can('appointments.confirm')) {
            throw new AuthorizationException('ليس لديك صلاحية تعديل موعد الحجز.');
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'اكتب سبب إعادة الجدولة.',
            ]);
        }

        $targetDate = Carbon::parse($newDate, SlotService::TIMEZONE)->startOfDay();
        $today = Carbon::now(SlotService::TIMEZONE)->startOfDay();
        $maxDaysAhead = max(1, Setting::getInt('booking_max_days_ahead', 30));

        if ($targetDate->lt($today) || $targetDate->gt($today->copy()->addDays($maxDaysAhead))) {
            throw ValidationException::withMessages([
                'appointment_date' => 'التاريخ الجديد غير متاح.',
            ]);
        }

        try {
            return DB::transaction(function () use (
                $appointment,
                $newDate,
                $newSlotTime,
                $newDoctor,
                $cleanReason,
                $by,
            ): Appointment {
                /** @var Appointment $locked */
                $locked = Appointment::query()->with('doctor')->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, [AppointmentStatus::Pending, AppointmentStatus::Confirmed], true)) {
                    throw ValidationException::withMessages([
                        'status' => 'لا يمكن إعادة جدولة حجز في هذه الحالة.',
                    ]);
                }

                $targetDoctor = $newDoctor
                    ? Doctor::query()->whereKey($newDoctor->id)->lockForUpdate()->firstOrFail()
                    : $locked->doctor;

                $oldDate = $locked->appointment_date->toDateString();
                $oldSlot = $locked->slot_time;
                $oldDoctorId = $locked->doctor_id;
                $oldSpecialtyId = $locked->doctor?->specialty_id;

                if ($targetDoctor && in_array($locked->type, [AppointmentType::Clinic, AppointmentType::Prosthetic], true)) {
                    if (filled($newSlotTime)) {
                        $sameSlotUnchanged = $oldDoctorId === $targetDoctor->id
                            && $oldDate === $newDate
                            && $oldSlot === $newSlotTime;

                        if (! $sameSlotUnchanged) {
                            if ($locked->source === AppointmentSource::Website) {
                                $slots = $this->slotService->availableSlots($targetDoctor, $newDate);
                                $matched = $slots->firstWhere('value', $newSlotTime);
                                if (! $matched || $matched['taken']) {
                                    throw ValidationException::withMessages([
                                        'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
                                    ]);
                                }
                            } else {
                                $conflict = Appointment::query()
                                    ->where('id', '!=', $locked->id)
                                    ->where('doctor_id', $targetDoctor->id)
                                    ->whereDate('appointment_date', $newDate)
                                    ->where('slot_time', $newSlotTime)
                                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                                    ->exists();
                                if ($conflict) {
                                    throw ValidationException::withMessages([
                                        'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
                                    ]);
                                }
                            }
                        }
                        $effectiveSlot = $newSlotTime;
                    } else {
                        $effectiveSlot = $this->resolveWalkinSlot($targetDoctor, $newDate);
                    }
                } else {
                    $effectiveSlot = filled($newSlotTime) ? substr(trim($newSlotTime), 0, 5) : $locked->slot_time;
                }

                $newSpecialtyId = $targetDoctor?->specialty_id;
                $needsNewQueue = $oldDate !== $newDate || $oldSpecialtyId !== $newSpecialtyId;
                $queueNumber = $needsNewQueue
                    ? $this->nextQueueNumber($newDate, $targetDoctor, $locked->type)
                    : $locked->queue_number;

                $locked->forceFill([
                    'doctor_id' => $targetDoctor?->id,
                    'appointment_date' => $newDate,
                    'slot_time' => $effectiveSlot,
                    'queue_number' => $queueNumber,
                ])->save();

                activity()
                    ->performedOn($locked)
                    ->causedBy($by)
                    ->withProperties([
                        'reason' => $cleanReason,
                        'old_date' => $oldDate,
                        'old_slot_time' => $oldSlot,
                        'old_doctor_id' => $oldDoctorId,
                        'new_date' => $newDate,
                        'new_slot_time' => $effectiveSlot,
                        'new_doctor_id' => $targetDoctor?->id,
                    ])
                    ->log('rescheduled_appointment');

                return $locked->fresh(['doctor', 'items', 'payments']);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'slot_time' => 'الميعاد ده اتحجز، اختار ميعاد تاني.',
            ]);
        }
    }

    /**
     * @param  array{choice: string, amount_piasters?: int|null, method?: PaymentMethod|null, reference?: string|null, note?: string|null}  $paymentData
     */
    public function applyPaymentChoice(Appointment $appointment, array $paymentData, User $by): void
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

    public function nextQueueNumber(string $date, ?Doctor $doctor, AppointmentType $type): int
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

    public function resolveWalkinSlot(?Doctor $lockedDoctor, string $date, ?string $preferredSlot = null): string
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
}
