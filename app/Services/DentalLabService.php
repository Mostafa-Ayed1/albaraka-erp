<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\DentalLabTransactionKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\DentalLabTransaction;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DentalLabService
{
    public const DENTAL_PROCEDURE_COMMISSION_PERCENT = 50;

    public const LAB_DOCTOR_COMMISSION_PERCENT = 25;

    public const EMERGENCY_DOCTOR_COMMISSION_PERCENT = 50;

    public function applyDentalSettlement(
        Appointment $appointment,
        int $invoiceTotalPiasters,
        ?DentalLab $lab,
        int $prostheticCostPiasters,
        ?string $prostheticDescription,
        User $by,
        ?int $consultationFeePiasters = null,
        ?int $consultationCommissionPercent = null,
    ): Appointment {
        return $this->persistPartnerSettlement(
            appointment: $appointment,
            invoiceTotalPiasters: $invoiceTotalPiasters,
            partner: $lab,
            partnerCostPiasters: $prostheticCostPiasters,
            description: $prostheticDescription,
            defaultDescription: 'تركيبة أسنان',
            labMode: null,
            procedureCommissionPercent: self::DENTAL_PROCEDURE_COMMISSION_PERCENT,
            consultationFeePiasters: $consultationFeePiasters,
            consultationCommissionPercent: $consultationCommissionPercent,
            referringDoctor: null,
            by: $by,
        );
    }

    public function applyLabSettlement(
        Appointment $appointment,
        int $invoiceTotalPiasters,
        string $labMode,
        ?DentalLab $externalLab,
        int $externalCostPiasters,
        ?string $description,
        ?Doctor $referringDoctor,
        User $by,
        ?int $consultationFeePiasters = null,
        ?int $consultationCommissionPercent = null,
    ): Appointment {
        if (! in_array($labMode, ['internal', 'external'], true)) {
            throw ValidationException::withMessages([
                'lab_mode' => 'نوع المعمل غير صحيح.',
            ]);
        }

        $effectivePartner = $labMode === 'external' ? $externalLab : null;
        $effectiveCost = $labMode === 'external' ? $externalCostPiasters : 0;

        return $this->persistPartnerSettlement(
            appointment: $appointment,
            invoiceTotalPiasters: $invoiceTotalPiasters,
            partner: $effectivePartner,
            partnerCostPiasters: $effectiveCost,
            description: $description,
            defaultDescription: 'أشعة / تحليل خارجي',
            labMode: $labMode,
            procedureCommissionPercent: self::LAB_DOCTOR_COMMISSION_PERCENT,
            consultationFeePiasters: $consultationFeePiasters,
            consultationCommissionPercent: $consultationCommissionPercent,
            referringDoctor: $referringDoctor,
            by: $by,
        );
    }

    protected function persistPartnerSettlement(
        Appointment $appointment,
        int $invoiceTotalPiasters,
        ?DentalLab $partner,
        int $partnerCostPiasters,
        ?string $description,
        string $defaultDescription,
        ?string $labMode,
        int $procedureCommissionPercent,
        ?int $consultationFeePiasters,
        ?int $consultationCommissionPercent,
        ?Doctor $referringDoctor,
        User $by,
    ): Appointment {
        if (! $by->can('appointments.manage_prosthetics')) {
            throw new AuthorizationException('ليس لديك صلاحية تعديل حساب التركيبات والمعامل.');
        }

        if ($invoiceTotalPiasters < 0 || $partnerCostPiasters < 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبالغ يجب أن تكون صفر أو أكبر.',
            ]);
        }

        if ($partnerCostPiasters > 0 && ! $partner) {
            throw ValidationException::withMessages([
                'dental_lab_id' => 'اختر الشركة أو المعمل الخارجي.',
            ]);
        }

        return DB::transaction(function () use (
            $appointment,
            $invoiceTotalPiasters,
            $partner,
            $partnerCostPiasters,
            $description,
            $defaultDescription,
            $labMode,
            $procedureCommissionPercent,
            $consultationFeePiasters,
            $consultationCommissionPercent,
            $referringDoctor,
            $by,
        ): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->with('doctor.specialty')->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === AppointmentStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن تعديل حجز ملغي.',
                ]);
            }

            if ($invoiceTotalPiasters < $locked->paid_piasters) {
                throw ValidationException::withMessages([
                    'invoice_total' => 'إجمالي الفاتورة أقل من المبلغ المدفوع بالفعل من المريض.',
                ]);
            }

            if ($referringDoctor && $locked->doctor_id === null) {
                $locked->setRelation('doctor', $referringDoctor->loadMissing('specialty'));
                $locked->doctor_id = $referringDoctor->id;
            }

            $consultFee = $consultationFeePiasters ?? ($locked->doctor_id ? $locked->consultation_fee_piasters : 0);
            $consultFee = max(0, $consultFee);

            if ($consultFee + $partnerCostPiasters > $invoiceTotalPiasters) {
                throw ValidationException::withMessages([
                    'prosthetic_cost' => 'مجموع الكشف وتكلفة الجهة الخارجية أكبر من إجمالي الفاتورة.',
                ]);
            }

            $consultPercent = $consultationCommissionPercent
                ?? $locked->consultation_commission_percent
                ?? ($locked->doctor?->effectiveCommissionPercent() ?? 0);
            $consultPercent = max(0, min(100, $consultPercent));

            $consultDocShare = ($consultFee > 0 && $consultPercent > 0)
                ? intdiv(($consultFee * $consultPercent) + 50, 100)
                : 0;
            $consultCenterShare = $consultFee - $consultDocShare;

            $oldLabId = $locked->dental_lab_id;
            $oldCost = $locked->prosthetic_cost_piasters;

            if ($oldLabId && $oldCost > 0 && ($oldLabId !== $partner?->id || $oldCost !== $partnerCostPiasters)) {
                /** @var DentalLab $oldLab */
                $oldLab = DentalLab::query()->whereKey($oldLabId)->lockForUpdate()->firstOrFail();

                DentalLabTransaction::query()->create([
                    'dental_lab_id' => $oldLab->id,
                    'appointment_id' => $locked->id,
                    'kind' => DentalLabTransactionKind::Reversal,
                    'amount_piasters' => $oldCost,
                    'description' => "تعديل/إلغاء بند خارجي — {$locked->patient_name} ({$locked->booking_code})",
                    'recorded_by' => $by->id,
                    'occurred_at' => now(),
                ]);

                $this->recalculateLabTotals($oldLab);
            }

            if ($partnerCostPiasters > 0 && $partner && ($oldLabId !== $partner->id || $oldCost !== $partnerCostPiasters)) {
                /** @var DentalLab $lockedPartner */
                $lockedPartner = DentalLab::query()->whereKey($partner->id)->lockForUpdate()->firstOrFail();

                $descText = filled($description)
                    ? trim($description)
                    : $defaultDescription;

                DentalLabTransaction::query()->create([
                    'dental_lab_id' => $lockedPartner->id,
                    'appointment_id' => $locked->id,
                    'kind' => DentalLabTransactionKind::Charge,
                    'amount_piasters' => $partnerCostPiasters,
                    'description' => "{$descText} — {$locked->patient_name} ({$locked->booking_code})",
                    'recorded_by' => $by->id,
                    'occurred_at' => now(),
                ]);

                $this->recalculateLabTotals($lockedPartner);
            }

            // Remaining after consultation & external partner cost is split by procedureCommissionPercent (50% dental, 25% lab)
            $procedureNet = max(0, $invoiceTotalPiasters - $consultFee - $partnerCostPiasters);
            $procedureDocShare = ($procedureNet > 0 && $procedureCommissionPercent > 0)
                ? intdiv(($procedureNet * $procedureCommissionPercent) + 50, 100)
                : 0;
            $procedureCenterShare = $procedureNet - $procedureDocShare;

            $totalDoctorShare = $consultDocShare + $procedureDocShare;
            $totalCenterShare = $consultCenterShare + $procedureCenterShare;

            $newPaymentStatus = match (true) {
                $locked->paid_piasters <= 0 => PaymentStatus::Unpaid,
                $locked->paid_piasters >= $invoiceTotalPiasters => PaymentStatus::Paid,
                default => PaymentStatus::Partial,
            };

            $locked->forceFill([
                'subtotal_piasters' => max(0, $invoiceTotalPiasters - $locked->home_visit_fee_piasters),
                'total_piasters' => $invoiceTotalPiasters,
                'payment_status' => $newPaymentStatus,
                'consultation_fee_piasters' => $consultFee,
                'consultation_commission_percent' => $consultFee > 0 ? $consultPercent : null,
                'consultation_doctor_share_piasters' => $consultDocShare,
                'consultation_center_share_piasters' => $consultCenterShare,
                'dental_lab_id' => $partnerCostPiasters > 0 ? $partner?->id : null,
                'lab_mode' => $labMode,
                'prosthetic_description' => filled($description) ? trim($description) : null,
                'prosthetic_cost_piasters' => $partnerCostPiasters,
                'doctor_commission_percent' => $procedureCommissionPercent,
                'doctor_share_piasters' => $totalDoctorShare,
                'center_share_piasters' => $totalCenterShare,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'invoice_total_piasters' => $invoiceTotalPiasters,
                    'consultation_fee_piasters' => $consultFee,
                    'consultation_commission_percent' => $consultPercent,
                    'consultation_doctor_share_piasters' => $consultDocShare,
                    'consultation_center_share_piasters' => $consultCenterShare,
                    'dental_lab_id' => $locked->dental_lab_id,
                    'lab_mode' => $labMode,
                    'prosthetic_cost_piasters' => $partnerCostPiasters,
                    'procedure_commission_percent' => $procedureCommissionPercent,
                    'doctor_share_piasters' => $totalDoctorShare,
                    'center_share_piasters' => $totalCenterShare,
                ])
                ->log($labMode ? 'updated_lab_settlement' : 'updated_dental_settlement');

            return $locked->fresh(['doctor', 'dentalLab', 'items', 'payments']);
        });
    }

    public function applyEmergencySettlement(
        Appointment $appointment,
        int $invoiceTotalPiasters,
        int $suppliesCostPiasters,
        ?Doctor $doctor,
        User $by,
    ): Appointment {
        if (! $by->can('appointments.manage_prosthetics')) {
            throw new AuthorizationException('ليس لديك صلاحية تعديل تسوية الطوارئ والمستلزمات.');
        }

        if ($invoiceTotalPiasters < 0 || $suppliesCostPiasters < 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبالغ يجب أن تكون صفر أو أكبر.',
            ]);
        }

        if ($suppliesCostPiasters > $invoiceTotalPiasters) {
            throw ValidationException::withMessages([
                'supplies_cost' => 'مبلغ المستلزمات لا يمكن أن يكون أكبر من إجمالي الفاتورة.',
            ]);
        }

        return DB::transaction(function () use (
            $appointment,
            $invoiceTotalPiasters,
            $suppliesCostPiasters,
            $doctor,
            $by,
        ): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->with('doctor.specialty')->whereKey($appointment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === AppointmentStatus::Cancelled) {
                throw ValidationException::withMessages([
                    'status' => 'لا يمكن تعديل حجز ملغي.',
                ]);
            }

            if ($invoiceTotalPiasters < $locked->paid_piasters) {
                throw ValidationException::withMessages([
                    'invoice_total' => 'إجمالي الفاتورة أقل من المبلغ المدفوع بالفعل من المريض.',
                ]);
            }

            if ($doctor) {
                $locked->setRelation('doctor', $doctor->loadMissing('specialty'));
                $locked->doctor_id = $doctor->id;
            }

            $netProfit = max(0, $invoiceTotalPiasters - $suppliesCostPiasters);
            $hasDoctor = $locked->doctor_id !== null;
            $doctorShare = $hasDoctor ? intdiv(($netProfit * self::EMERGENCY_DOCTOR_COMMISSION_PERCENT) + 50, 100) : 0;
            $centerShare = $netProfit - $doctorShare;

            $newPaymentStatus = match (true) {
                $locked->paid_piasters <= 0 => PaymentStatus::Unpaid,
                $locked->paid_piasters >= $invoiceTotalPiasters => PaymentStatus::Paid,
                default => PaymentStatus::Partial,
            };

            $locked->forceFill([
                'subtotal_piasters' => max(0, $invoiceTotalPiasters - $locked->home_visit_fee_piasters),
                'total_piasters' => $invoiceTotalPiasters,
                'payment_status' => $newPaymentStatus,
                'consultation_fee_piasters' => 0,
                'consultation_commission_percent' => null,
                'consultation_doctor_share_piasters' => 0,
                'consultation_center_share_piasters' => 0,
                'supplies_cost_piasters' => $suppliesCostPiasters,
                'doctor_commission_percent' => $hasDoctor ? self::EMERGENCY_DOCTOR_COMMISSION_PERCENT : null,
                'doctor_share_piasters' => $doctorShare,
                'center_share_piasters' => $centerShare,
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'invoice_total_piasters' => $invoiceTotalPiasters,
                    'supplies_cost_piasters' => $suppliesCostPiasters,
                    'doctor_share_piasters' => $doctorShare,
                    'center_share_piasters' => $centerShare,
                ])
                ->log('updated_emergency_settlement');

            return $locked->fresh(['doctor', 'items', 'payments']);
        });
    }

    public function recordLabPayment(
        DentalLab $lab,
        int $amountPiasters,
        PaymentMethod $method,
        ?string $reference,
        ?string $description,
        User $by,
    ): DentalLabTransaction {
        if (! $by->can('dental_labs.pay')) {
            throw new AuthorizationException('ليس لديك صلاحية تسجيل دفعات للشركات أو المعامل.');
        }

        if ($amountPiasters <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'يجب أن يكون المبلغ أكبر من صفر.',
            ]);
        }

        $cleanRef = $reference !== null ? trim($reference) : null;
        if ($method->requiresReference() && blank($cleanRef)) {
            throw ValidationException::withMessages([
                'reference' => 'اكتب رقم العملية.',
            ]);
        }

        return DB::transaction(function () use ($lab, $amountPiasters, $method, $cleanRef, $description, $by): DentalLabTransaction {
            /** @var DentalLab $locked */
            $locked = DentalLab::query()->whereKey($lab->id)->lockForUpdate()->firstOrFail();

            $this->recalculateLabTotals($locked);

            if ($amountPiasters > $locked->balance_piasters) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ أكبر من الرصيد المتبقي.',
                ]);
            }

            $tx = DentalLabTransaction::query()->create([
                'dental_lab_id' => $locked->id,
                'appointment_id' => null,
                'kind' => DentalLabTransactionKind::Payment,
                'amount_piasters' => $amountPiasters,
                'description' => filled($description) ? trim($description) : 'دفعة سداد',
                'payment_method' => $method,
                'reference' => $cleanRef ?: null,
                'recorded_by' => $by->id,
                'occurred_at' => now(),
            ]);

            $this->recalculateLabTotals($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'transaction_id' => $tx->id,
                    'amount_piasters' => $amountPiasters,
                    'method' => $method->value,
                    'reference' => $cleanRef,
                    'balance_piasters' => $locked->balance_piasters,
                ])
                ->log('paid_dental_lab');

            return $tx;
        });
    }

    public function reverseAppointmentProstheticIfAny(Appointment $appointment, User $by): void
    {
        if (! $appointment->dental_lab_id || $appointment->prosthetic_cost_piasters <= 0) {
            return;
        }

        /** @var DentalLab|null $lab */
        $lab = DentalLab::query()->whereKey($appointment->dental_lab_id)->lockForUpdate()->first();
        if ($lab) {
            DentalLabTransaction::query()->create([
                'dental_lab_id' => $lab->id,
                'appointment_id' => $appointment->id,
                'kind' => DentalLabTransactionKind::Reversal,
                'amount_piasters' => $appointment->prosthetic_cost_piasters,
                'description' => "إلغاء حجز {$appointment->booking_code} — {$appointment->patient_name}",
                'recorded_by' => $by->id,
                'occurred_at' => now(),
            ]);

            $this->recalculateLabTotals($lab);
        }

        $appointment->forceFill([
            'prosthetic_cost_piasters' => 0,
            'doctor_share_piasters' => 0,
            'center_share_piasters' => 0,
        ])->save();
    }

    public function recalculateLabTotals(DentalLab $lab): void
    {
        $charges = (int) $lab->transactions()
            ->where('kind', DentalLabTransactionKind::Charge->value)
            ->sum('amount_piasters');

        $reversals = (int) $lab->transactions()
            ->where('kind', DentalLabTransactionKind::Reversal->value)
            ->sum('amount_piasters');

        $payments = (int) $lab->transactions()
            ->where('kind', DentalLabTransactionKind::Payment->value)
            ->sum('amount_piasters');

        $totalBilled = max(0, $charges - $reversals);
        $balance = $totalBilled - $payments;

        $lab->forceFill([
            'total_billed_piasters' => $totalBilled,
            'total_paid_piasters' => $payments,
            'balance_piasters' => $balance,
        ])->save();
    }
}
