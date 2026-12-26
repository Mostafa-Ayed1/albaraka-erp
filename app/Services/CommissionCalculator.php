<?php

namespace App\Services;

use App\Models\Appointment;

class CommissionCalculator
{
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
