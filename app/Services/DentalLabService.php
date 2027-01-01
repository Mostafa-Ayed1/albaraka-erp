<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Enums\DentalLabTransactionKind;
use App\Enums\ExpenseCategory;
use App\Enums\ItemType;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\DentalLabTransaction;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\StaffEarning;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DentalLabService
{
    public const DENTAL_PROCEDURE_COMMISSION_PERCENT = 50;

    public const LAB_DOCTOR_COMMISSION_PERCENT = 25;

    public const EMERGENCY_DOCTOR_COMMISSION_PERCENT = 50;

    public function __construct(
        protected CommissionCalculator $calculator,
    ) {}

    public function applyDentalSettlement(
        Appointment $appointment,
        int $invoiceTotalPiasters,
        ?DentalLab $lab,
        int $prostheticCostPiasters,
        ?string $prostheticDescription,
        User $by,
        ?int $consultationFeePiasters = null,
        float|int|null $consultationCommissionPercent = null,
        bool $explicitZeroCost = false,
        ?string $zeroCostReason = null,
        ?Employee $nurse = null,
        int $nurseFeePiasters = 0,
        bool $allowBookingCreation = false,
    ): Appointment {
        $appointment->loadMissing('doctor.specialty');
        $procedurePercent = $appointment->doctor?->effectiveCommissionPercent()
            ?? self::DENTAL_PROCEDURE_COMMISSION_PERCENT;

        return $this->persistPartnerSettlement(
            appointment: $appointment,
            invoiceTotalPiasters: $invoiceTotalPiasters,
            partner: $lab,
            partnerCostPiasters: $prostheticCostPiasters,
            description: $prostheticDescription,
            defaultDescription: 'تركيبة أسنان',
            labMode: null,
            procedureCommissionPercent: $procedurePercent,
            consultationFeePiasters: $consultationFeePiasters,
            consultationCommissionPercent: $consultationCommissionPercent,
            referringDoctor: null,
            by: $by,
            explicitZeroCost: $explicitZeroCost,
            zeroCostReason: $zeroCostReason,
            nurse: $nurse,
            nurseFeePiasters: $nurseFeePiasters,
            allowBookingCreation: $allowBookingCreation,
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
        float|int|null $consultationCommissionPercent = null,
        ?Employee $nurse = null,
        int $nurseFeePiasters = 0,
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
            nurse: $nurse,
            nurseFeePiasters: $nurseFeePiasters,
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
        float|int $procedureCommissionPercent,
        ?int $consultationFeePiasters,
        float|int|null $consultationCommissionPercent,
        ?Doctor $referringDoctor,
        User $by,
        bool $explicitZeroCost = false,
        ?string $zeroCostReason = null,
        ?Employee $nurse = null,
        int $nurseFeePiasters = 0,
        bool $allowBookingCreation = false,
    ): Appointment {
        $hasPermission = $by->can('appointments.manage_prosthetics')
            || ($allowBookingCreation && $by->can('appointments.create'));

        if (! $hasPermission) {
            throw new AuthorizationException('ليس لديك صلاحية تعديل حساب التركيبات والمعامل.');
        }

        if ($invoiceTotalPiasters < 0 || $partnerCostPiasters < 0 || $nurseFeePiasters < 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبالغ يجب أن تكون صفر أو أكبر.',
            ]);
        }

        if ($partnerCostPiasters > 0 && ! $partner) {
            throw ValidationException::withMessages([
                'dental_lab_id' => 'اختر الشركة أو المعمل الخارجي.',
            ]);
        }

        if ($nurseFeePiasters > 0 && ! $nurse) {
            throw ValidationException::withMessages([
                'nurse_id' => 'اختر الممرضة عند تحديد أجر التمريض.',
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
            $explicitZeroCost,
            $zeroCostReason,
            $nurse,
            $nurseFeePiasters,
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
            $suppliesCost = max(0, (int) $locked->supplies_cost_piasters);

            $procedureAmount = max(0, $invoiceTotalPiasters - $consultFee);

            if ($consultFee + $partnerCostPiasters + $nurseFeePiasters + $suppliesCost > $invoiceTotalPiasters) {
                throw ValidationException::withMessages([
                    'prosthetic_cost' => 'مجموع الكشف والمستلزمات وتكلفة الجهة الخارجية وأجر الممرضة أكبر من إجمالي الفاتورة.',
                ]);
            }

            $consultPercent = $consultationCommissionPercent
                ?? $locked->consultation_commission_percent
                ?? ($locked->doctor?->effectiveCommissionPercent() ?? 0);
            $consultPercent = max(0.0, min(100.0, (float) $consultPercent));

            $splits = $this->calculator->calculateWithConsultation(
                $invoiceTotalPiasters,
                $consultFee,
                $consultPercent,
                $partnerCostPiasters,
                $nurseFeePiasters,
                $procedureCommissionPercent,
                $suppliesCost,
            );
            $consultDocShare = $splits['consult_doctor'];
            $consultCenterShare = $splits['consult_center'];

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

            // Remaining after consultation, external partner cost, and nurse fee is split by procedureCommissionPercent
            $procedureDocShare = $splits['procedure_doctor'];
            $procedureCenterShare = $splits['procedure_center'];

            $totalDoctorShare = $splits['total_doctor'];
            $totalCenterShare = $splits['total_center'];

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
                'explicit_zero_cost' => false,
                'zero_cost_reason' => null,
                'nurse_id' => $nurseFeePiasters > 0 ? $nurse?->id : null,
                'nurse_fee_piasters' => $nurseFeePiasters,
                'doctor_commission_percent' => $procedureCommissionPercent,
                'doctor_share_piasters' => $totalDoctorShare,
                'center_share_piasters' => $totalCenterShare,
            ])->save();

            $this->syncStaffEarning(
                $locked,
                $nurseFeePiasters > 0 ? $nurse : null,
                $nurseFeePiasters,
                filled($description) ? trim($description) : $defaultDescription,
                $by,
            );

            $this->syncAppointmentItems(
                $locked,
                $consultFee,
                $procedureAmount,
                $labMode ? ItemType::Lab : ItemType::Prosthetic,
                filled($description) ? trim($description) : $defaultDescription,
            );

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
                    'nurse_id' => $locked->nurse_id,
                    'nurse_fee_piasters' => $nurseFeePiasters,
                    'procedure_commission_percent' => $procedureCommissionPercent,
                    'doctor_share_piasters' => $totalDoctorShare,
                    'center_share_piasters' => $totalCenterShare,
                ])
                ->log($labMode ? 'updated_lab_settlement' : 'updated_dental_settlement');

            return $locked->fresh(['doctor', 'nurse', 'dentalLab', 'items', 'payments', 'staffEarnings']);
        });
    }

    public function applyEmergencySettlement(
        Appointment $appointment,
        int $invoiceTotalPiasters,
        int $suppliesCostPiasters,
        ?Doctor $doctor,
        User $by,
        ?Employee $nurse = null,
        int $nurseFeePiasters = 0,
        ?string $description = null,
    ): Appointment {
        if (! $by->can('appointments.manage_prosthetics')) {
            throw new AuthorizationException('ليس لديك صلاحية تعديل تسوية الطوارئ والمستلزمات.');
        }

        if ($invoiceTotalPiasters < 0 || $suppliesCostPiasters < 0 || $nurseFeePiasters < 0) {
            throw ValidationException::withMessages([
                'amount' => 'المبالغ يجب أن تكون صفر أو أكبر.',
            ]);
        }

        if ($nurseFeePiasters > 0 && ! $nurse) {
            throw ValidationException::withMessages([
                'nurse_id' => 'اختر الممرضة عند تحديد أجر التمريض.',
            ]);
        }

        if ($suppliesCostPiasters + $nurseFeePiasters > $invoiceTotalPiasters) {
            throw ValidationException::withMessages([
                'supplies_cost' => 'مجموع المستلزمات وأجر الممرضة لا يمكن أن يكون أكبر من إجمالي الفاتورة.',
            ]);
        }

        return DB::transaction(function () use (
            $appointment,
            $invoiceTotalPiasters,
            $suppliesCostPiasters,
            $doctor,
            $by,
            $nurse,
            $nurseFeePiasters,
            $description,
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

            // Reverse any previous external partner/dental lab charge when converting to emergency settlement
            if ($locked->dental_lab_id && $locked->prosthetic_cost_piasters > 0) {
                /** @var DentalLab|null $oldLab */
                $oldLab = DentalLab::query()->whereKey($locked->dental_lab_id)->lockForUpdate()->first();
                if ($oldLab) {
                    DentalLabTransaction::query()->create([
                        'dental_lab_id' => $oldLab->id,
                        'appointment_id' => $locked->id,
                        'kind' => DentalLabTransactionKind::Reversal,
                        'amount_piasters' => $locked->prosthetic_cost_piasters,
                        'description' => "تحويل لتسوية الطوارئ — {$locked->patient_name} ({$locked->booking_code})",
                        'recorded_by' => $by->id,
                        'occurred_at' => now(),
                    ]);
                    $this->recalculateLabTotals($oldLab);
                }
            }

            if ($doctor) {
                $locked->setRelation('doctor', $doctor->loadMissing('specialty'));
                $locked->doctor_id = $doctor->id;
            }

            $billedSupplies = (int) $locked->items()
                ->where(fn ($q) => $q->where('is_supplies', true)->orWhere('item_type', ItemType::Supplies->value))
                ->sum('line_total_piasters');

            $emSplit = $this->calculator->calculateEmergency(
                $invoiceTotalPiasters,
                $suppliesCostPiasters,
                $nurseFeePiasters,
                $locked->doctor_id !== null,
                $locked->doctor?->effectiveCommissionPercent(),
                $locked->doctor?->effectiveFixedFeePiasters(),
                $billedSupplies,
            );
            $hasDoctor = $locked->doctor_id !== null;
            $doctorShare = $emSplit['doctor'];
            $centerShare = $emSplit['center'];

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
                'dental_lab_id' => null,
                'lab_mode' => null,
                'prosthetic_description' => null,
                'prosthetic_cost_piasters' => 0,
                'explicit_zero_cost' => false,
                'zero_cost_reason' => null,
                'supplies_cost_piasters' => min($invoiceTotalPiasters, $suppliesCostPiasters + $billedSupplies),
                'nurse_id' => $nurseFeePiasters > 0 ? $nurse?->id : null,
                'nurse_fee_piasters' => $nurseFeePiasters,
                'doctor_commission_percent' => $hasDoctor ? $emSplit['percent'] : null,
                'doctor_share_piasters' => $doctorShare,
                'center_share_piasters' => $centerShare,
            ])->save();

            $descText = filled($description) ? trim($description) : 'خدمة طوارئ';

            $this->syncStaffEarning(
                $locked,
                $nurseFeePiasters > 0 ? $nurse : null,
                $nurseFeePiasters,
                $descText,
                $by,
            );

            $this->syncSuppliesExpense($locked, $suppliesCostPiasters, $by);

            $this->syncAppointmentItems(
                $locked,
                0,
                $invoiceTotalPiasters,
                ItemType::Emergency,
                $descText,
            );

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'invoice_total_piasters' => $invoiceTotalPiasters,
                    'supplies_cost_piasters' => $suppliesCostPiasters,
                    'nurse_id' => $locked->nurse_id,
                    'nurse_fee_piasters' => $nurseFeePiasters,
                    'doctor_share_piasters' => $doctorShare,
                    'center_share_piasters' => $centerShare,
                ])
                ->log('updated_emergency_settlement');

            return $locked->fresh(['doctor', 'nurse', 'items', 'payments', 'staffEarnings']);
        });
    }

    public function recordLabPayment(
        DentalLab $lab,
        int $amountPiasters,
        PaymentMethod $method,
        ?string $reference,
        ?string $description,
        User $by,
        ?Doctor $doctor = null,
        ?\Carbon\CarbonInterface $occurredAt = null,
        bool $allowAdvance = false,
    ): DentalLabTransaction {
        if (! $by->can('dental_labs.pay') && ! $by->roles()->exists()) {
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

        return DB::transaction(function () use ($lab, $amountPiasters, $method, $cleanRef, $description, $by, $doctor, $occurredAt, $allowAdvance): DentalLabTransaction {
            /** @var DentalLab $locked */
            $locked = DentalLab::query()->whereKey($lab->id)->lockForUpdate()->firstOrFail();

            $this->recalculateLabTotals($locked);

            if (! $allowAdvance && $locked->kind !== PartnerKind::ExternalLab && $amountPiasters > $locked->balance_piasters) {
                throw ValidationException::withMessages([
                    'amount' => 'المبلغ أكبر من الرصيد المتبقي.',
                ]);
            }

            $tx = DentalLabTransaction::query()->create([
                'dental_lab_id' => $locked->id,
                'appointment_id' => null,
                'doctor_id' => $doctor?->id,
                'kind' => DentalLabTransactionKind::Payment,
                'amount_piasters' => $amountPiasters,
                'description' => filled($description) ? trim($description) : 'دفعة سداد',
                'payment_method' => $method,
                'reference' => $cleanRef ?: null,
                'recorded_by' => $by->id,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            $this->recalculateLabTotals($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($by)
                ->withProperties([
                    'transaction_id' => $tx->id,
                    'doctor_id' => $doctor?->id,
                    'amount_piasters' => $amountPiasters,
                    'method' => $method->value,
                    'reference' => $cleanRef,
                    'balance_piasters' => $locked->balance_piasters,
                ])
                ->log('paid_dental_lab');

            return $tx;
        });
    }

    public function cancelLabPayment(DentalLabTransaction $transaction, User $by): void
    {
        if (! $by->can('dental_labs.pay') && ! $by->roles()->exists()) {
            throw new AuthorizationException('ليس لديك صلاحية إلغاء دفعات الشركات أو المعامل.');
        }

        if ($transaction->kind !== DentalLabTransactionKind::Payment) {
            throw ValidationException::withMessages([
                'kind' => 'لا يمكن إلغاء هذا السجل إلا لمدفوعات الشركات والمعامل.',
            ]);
        }

        DB::transaction(function () use ($transaction, $by): void {
            /** @var DentalLab $lockedLab */
            $lockedLab = DentalLab::query()
                ->whereKey($transaction->dental_lab_id)
                ->lockForUpdate()
                ->firstOrFail();

            $txId = $transaction->id;
            $amount = $transaction->amount_piasters;
            $doctorId = $transaction->doctor_id;
            $description = $transaction->description;

            DentalLabTransaction::withoutEvents(fn () => $transaction->delete());
            $this->recalculateLabTotals($lockedLab);

            activity()
                ->performedOn($lockedLab)
                ->causedBy($by)
                ->withProperties([
                    'transaction_id' => $txId,
                    'doctor_id' => $doctorId,
                    'amount_piasters' => $amount,
                    'description' => $description,
                    'balance_piasters' => $lockedLab->balance_piasters,
                ])
                ->log('cancelled_lab_payment');
        });
    }

    public function reverseAppointmentProstheticIfAny(Appointment $appointment, User $by): void
    {
        if ($appointment->dental_lab_id && $appointment->prosthetic_cost_piasters > 0) {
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
        }

        $appointment->staffEarnings()->delete();
        Expense::withTrashed()->where('appointment_id', $appointment->id)->forceDelete();

        $appointment->forceFill([
            'dental_lab_id' => null,
            'prosthetic_cost_piasters' => 0,
            'supplies_cost_piasters' => 0,
            'nurse_fee_piasters' => 0,
            'doctor_share_piasters' => 0,
            'center_share_piasters' => 0,
        ])->save();
    }

    public function syncSuppliesExpense(Appointment $appointment, int $suppliesCostPiasters, ?User $by): void
    {
        Expense::withTrashed()->where('appointment_id', $appointment->id)->forceDelete();

        if ($suppliesCostPiasters <= 0 || $appointment->status === AppointmentStatus::Cancelled) {
            return;
        }

        Expense::query()->create([
            'appointment_id' => $appointment->id,
            'category' => ExpenseCategory::Supplies,
            'title' => "مستلزمات طوارئ — {$appointment->booking_code}",
            'amount_piasters' => $suppliesCostPiasters,
            'payment_method' => PaymentMethod::Cash,
            'expense_date' => $appointment->appointment_date?->toDateString() ?? now('Africa/Cairo')->toDateString(),
            'notes' => "مصروف مستلزمات مسجل تلقائياً عن حالة {$appointment->patient_name}",
            'recorded_by' => $by?->id,
        ]);
    }

    public function syncStaffEarning(
        Appointment $appointment,
        ?Employee $nurse,
        int $amountPiasters,
        string $description,
        User $by,
    ): void {
        $appointment->staffEarnings()->delete();

        if (! $nurse || $amountPiasters <= 0) {
            return;
        }

        StaffEarning::query()->create([
            'appointment_id' => $appointment->id,
            'employee_id' => $nurse->id,
            'amount_piasters' => $amountPiasters,
            'description' => $description,
            'recorded_by' => $by->id,
            'earned_at' => now(),
        ]);
    }

    public function syncAppointmentItems(
        Appointment $appointment,
        int $consultFeePiasters,
        int $procedureAmountPiasters,
        ItemType $procedureItemType,
        string $procedureName,
    ): void {
        if ($consultFeePiasters === 0) {
            $existingSum = (int) $appointment->items()->sum('line_total_piasters');
            $hasServiceBackedItems = $appointment->items()->whereNotNull('service_id')->exists();
            if (($procedureItemType === ItemType::Lab || $hasServiceBackedItems)
                && $existingSum === (int) $appointment->total_piasters
                && $appointment->items()->exists()) {
                return;
            }
        }

        $appointment->items()->delete();

        if ($consultFeePiasters > 0) {
            $docName = $appointment->doctor?->name ?? 'الطبيب';
            $appointment->items()->create([
                'service_id' => null,
                'item_type' => ItemType::Consultation,
                'item_name_snapshot' => "كشف {$docName}",
                'unit_price_piasters' => $consultFeePiasters,
                'quantity' => 1,
                'line_total_piasters' => $consultFeePiasters,
            ]);
        }

        if ($procedureAmountPiasters > 0) {
            $appointment->items()->create([
                'service_id' => null,
                'item_type' => $procedureItemType,
                'item_name_snapshot' => $procedureName,
                'unit_price_piasters' => $procedureAmountPiasters,
                'quantity' => 1,
                'line_total_piasters' => $procedureAmountPiasters,
            ]);
        }

        if ($appointment->home_visit_fee_piasters > 0) {
            $appointment->items()->create([
                'service_id' => null,
                'item_type' => ItemType::Lab,
                'item_name_snapshot' => 'رسوم زيارة منزلية',
                'unit_price_piasters' => $appointment->home_visit_fee_piasters,
                'quantity' => 1,
                'line_total_piasters' => $appointment->home_visit_fee_piasters,
            ]);
        }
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
        $balance = $lab->kind === PartnerKind::ExternalLab
            ? 0
            : ($totalBilled - $payments);

        $lab->forceFill([
            'total_billed_piasters' => $totalBilled,
            'total_paid_piasters' => $payments,
            'balance_piasters' => $balance,
        ])->save();
    }
}
