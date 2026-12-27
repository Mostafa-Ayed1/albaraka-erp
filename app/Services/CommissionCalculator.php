<?php

namespace App\Services;

use App\Enums\PaymentKind;
use App\Enums\WorkShift;
use App\Models\Appointment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CommissionCalculator
{
    /**
     * Proportional shares (and direct cost coverage) earned up to a cumulative paid amount.
     *
     * @return array{consult_doctor: int, doctor: int, center: int, direct_cost: int}
     */
    public function cumulativeEarnedShares(
        int $totalPiasters,
        int $cumulativePaidPiasters,
        int $fullConsultDoctorSharePiasters,
        int $fullDoctorSharePiasters,
        int $fullCenterSharePiasters,
        int $fullDirectCostPiasters = 0,
    ): array {
        if ($totalPiasters <= 0 || $cumulativePaidPiasters <= 0) {
            return ['consult_doctor' => 0, 'doctor' => 0, 'center' => 0, 'direct_cost' => 0];
        }

        $cappedPaid = min($totalPiasters, $cumulativePaidPiasters);
        if ($cappedPaid >= $totalPiasters) {
            return [
                'consult_doctor' => $fullConsultDoctorSharePiasters,
                'doctor' => $fullDoctorSharePiasters,
                'center' => $fullCenterSharePiasters,
                'direct_cost' => $fullDirectCostPiasters,
            ];
        }

        $half = intdiv($totalPiasters, 2);

        return [
            'consult_doctor' => intdiv(($fullConsultDoctorSharePiasters * $cappedPaid) + $half, $totalPiasters),
            'doctor' => intdiv(($fullDoctorSharePiasters * $cappedPaid) + $half, $totalPiasters),
            'center' => intdiv(($fullCenterSharePiasters * $cappedPaid) + $half, $totalPiasters),
            'direct_cost' => intdiv(($fullDirectCostPiasters * $cappedPaid) + $half, $totalPiasters),
        ];
    }

    /**
     * Compute per-payment earned deltas across an ordered collection of payments in a period.
     *
     * @param  Collection<int, object>  $periodPayments  Ordered chronologically by (paid_at, id)
     * @param  array<int, int>  $priorPaidByAppt  Cumulative net piasters paid strictly before period start per appointment_id
     * @param  array<int, object>  $appointmentsById  Appointment objects keyed by appointment id
     * @return array<int, array{
     *     appointment: object,
     *     shift: WorkShift,
     *     paid_delta: int,
     *     direct_cost_delta: int,
     *     consult_doctor_delta: int,
     *     doctor_delta: int,
     *     center_delta: int,
     * }>
     */
    public function computePaymentEarnedEvents(
        Collection $periodPayments,
        array $priorPaidByAppt,
        array $appointmentsById,
    ): array {
        $runningPaid = $priorPaidByAppt;
        $events = [];

        foreach ($periodPayments as $payment) {
            $apptId = (int) ($payment->appointment_id ?? 0);
            $appt = $appointmentsById[$apptId] ?? null;
            if ($appt === null) {
                continue;
            }

            $total = (int) $appt->total_piasters;
            $directCost = (int) ($appt->direct_cost_piasters
                ?? ((int) ($appt->prosthetic_cost_piasters ?? 0)
                    + (int) ($appt->supplies_cost_piasters ?? 0)
                    + (int) ($appt->nurse_fee_piasters ?? 0)));

            $prevCum = max(0, (int) ($runningPaid[$apptId] ?? 0));
            $kind = $payment->kind instanceof PaymentKind
                ? $payment->kind
                : PaymentKind::from((string) $payment->kind);
            $signed = ($kind === PaymentKind::Refund ? -1 : 1) * (int) $payment->amount_piasters;
            $nextCum = max(0, $prevCum + $signed);
            $runningPaid[$apptId] = $nextCum;

            $prevShares = $this->cumulativeEarnedShares(
                $total,
                $prevCum,
                (int) $appt->consultation_doctor_share_piasters,
                (int) $appt->doctor_share_piasters,
                (int) $appt->center_share_piasters,
                $directCost,
            );
            $nextShares = $this->cumulativeEarnedShares(
                $total,
                $nextCum,
                (int) $appt->consultation_doctor_share_piasters,
                (int) $appt->doctor_share_piasters,
                (int) $appt->center_share_piasters,
                $directCost,
            );

            $paidDelta = min($total, $nextCum) - min($total, $prevCum);
            $paidAt = $payment->paid_at instanceof \Carbon\CarbonInterface
                ? $payment->paid_at
                : Carbon::parse($payment->paid_at);

            $events[] = [
                'appointment' => $appt,
                'shift' => WorkShift::fromCarbon($paidAt),
                'paid_delta' => $paidDelta,
                'direct_cost_delta' => $nextShares['direct_cost'] - $prevShares['direct_cost'],
                'consult_doctor_delta' => $nextShares['consult_doctor'] - $prevShares['consult_doctor'],
                'doctor_delta' => $nextShares['doctor'] - $prevShares['doctor'],
                'center_delta' => $nextShares['center'] - $prevShares['center'],
            ];
        }

        return $events;
    }
    /**
     * Single source of truth for splitting any net piaster amount by doctor percentage.
     *
     * @return array{doctor: int, center: int}
     */
    public function split(int $netAmountPiasters, int $doctorPercent): array
    {
        $net = max(0, $netAmountPiasters);
        $pct = max(0, min(100, $doctorPercent));

        if ($net === 0 || $pct === 0) {
            return ['doctor' => 0, 'center' => $net];
        }

        $doctorShare = intdiv(($net * $pct) + 50, 100);

        return [
            'doctor' => $doctorShare,
            'center' => $net - $doctorShare,
        ];
    }

    /**
     * Single source of truth for direct case costs deducted before profit sharing.
     */
    public function appointmentDirectCostPiasters(Appointment $appointment): int
    {
        return (int) $appointment->prosthetic_cost_piasters
            + (int) $appointment->supplies_cost_piasters
            + (int) $appointment->nurse_fee_piasters;
    }

    /**
     * @return array{net: int, doctor: int, center: int, percent: ?int}
     */
    public function calculateEmergency(
        int $totalPricePiasters,
        int $suppliesCostPiasters,
        int $nurseFeePiasters,
        bool $hasDoctor,
        ?int $doctorPercent = null,
        ?int $fixedDoctorFeePiasters = null,
        int $billedSuppliesPiasters = 0,
    ): array {
        $net = max(0, $totalPricePiasters - $suppliesCostPiasters - $billedSuppliesPiasters - $nurseFeePiasters);

        if (! $hasDoctor) {
            return [
                'net' => $net,
                'doctor' => 0,
                'center' => $net + $billedSuppliesPiasters,
                'percent' => null,
            ];
        }

        if ($fixedDoctorFeePiasters !== null && $fixedDoctorFeePiasters > 0) {
            $doctorShare = min($net, $fixedDoctorFeePiasters);

            return [
                'net' => $net,
                'doctor' => $doctorShare,
                'center' => max(0, $net - $doctorShare) + $billedSuppliesPiasters,
                'percent' => null,
            ];
        }

        $effectivePercent = $doctorPercent ?? DentalLabService::EMERGENCY_DOCTOR_COMMISSION_PERCENT;
        $split = $this->split($net, $effectivePercent);

        return [
            'net' => $net,
            'doctor' => $split['doctor'],
            'center' => $split['center'] + $billedSuppliesPiasters,
            'percent' => $effectivePercent,
        ];
    }

    /**
     * @return array{
     *     consult_doctor: int,
     *     consult_center: int,
     *     procedure_net: int,
     *     procedure_doctor: int,
     *     procedure_center: int,
     *     total_doctor: int,
     *     total_center: int,
     * }
     */
    public function calculateWithConsultation(
        int $invoiceTotalPiasters,
        int $consultFeePiasters,
        int $consultPercent,
        int $partnerCostPiasters,
        int $nurseFeePiasters,
        int $procedurePercent,
        int $suppliesCostPiasters = 0,
    ): array {
        $consultSplit = $this->split($consultFeePiasters, $consultPercent);

        $procedureNet = max(0, $invoiceTotalPiasters - $consultFeePiasters - $partnerCostPiasters - $nurseFeePiasters - $suppliesCostPiasters);
        $procedureSplit = $this->split($procedureNet, $procedurePercent);

        return [
            'consult_doctor' => $consultSplit['doctor'],
            'consult_center' => $consultSplit['center'],
            'procedure_net' => $procedureNet,
            'procedure_doctor' => $procedureSplit['doctor'],
            'procedure_center' => $procedureSplit['center'] + $suppliesCostPiasters,
            'total_doctor' => $consultSplit['doctor'] + $procedureSplit['doctor'],
            'total_center' => $consultSplit['center'] + $procedureSplit['center'] + $suppliesCostPiasters,
        ];
    }
}
