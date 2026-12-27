<?php

namespace App\Services;

use App\Enums\AdjustmentKind;
use App\Enums\AppointmentStatus;
use App\Enums\DentalLabTransactionKind;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Enums\WorkShift;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\DentalLabTransaction;
use App\Models\EmployeeAdjustment;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\StaffEarning;
use App\Models\Workstation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinancialReportService
{
    public function summarize(Carbon|string $from, Carbon|string $to, ?WorkShift $shift = null, ?Workstation $workstation = null): array
    {
        $fromAt = ($from instanceof Carbon ? $from->copy() : Carbon::parse($from, 'Africa/Cairo'))
            ->setTimezone('Africa/Cairo')
            ->startOfDay();
        $toAt = ($to instanceof Carbon ? $to->copy() : Carbon::parse($to, 'Africa/Cairo'))
            ->setTimezone('Africa/Cairo')
            ->endOfDay();

        $fromDate = $fromAt->toDateString();
        $toDate = $toAt->toDateString();
        $fromUtc = $fromAt->copy()->utc();
        $toUtc = $toAt->copy()->utc();

        $wsSpecialtyIds = $workstation
            ? $workstation->specialties()->pluck('specialties.id')->map(fn ($id): int => (int) $id)->all()
            : [];
        $wsUserIds = $workstation
            ? $workstation->users()->pluck('users.id')->map(fn ($id): int => (int) $id)->all()
            : [];

        // 1. Cash receipts & refunds in the period (Cash Basis)
        $payments = Payment::query()
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->when($workstation !== null, fn (Builder $q) => $q->whereHas(
                'appointment',
                fn (Builder $aq) => $workstation->scopeAppointments($aq),
            ))
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get(['appointment_id', 'kind', 'method', 'amount_piasters', 'paid_at']);

        $paidApptIdsInRange = $payments->pluck('appointment_id')->unique()->filter()->values()->all();

        // Cumulative paid strictly before period start per appointment (for proportional earning across partial payments)
        $priorPaidByAppt = ! empty($paidApptIdsInRange)
            ? Payment::query()
                ->whereIn('appointment_id', $paidApptIdsInRange)
                ->where('paid_at', '<', $fromUtc)
                ->selectRaw('appointment_id, GREATEST(0, COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0)) as prior_paid', [PaymentKind::Payment->value])
                ->groupBy('appointment_id')
                ->pluck('prior_paid', 'appointment_id')
                ->map(fn ($v): int => (int) $v)
                ->all()
            : [];

        // First payment timestamp per paid appointment (for nurse earnings shift attribution)
        $firstPaidRows = Payment::query()
            ->where('kind', PaymentKind::Payment->value)
            ->when($workstation !== null, fn (Builder $q) => $q->whereHas(
                'appointment',
                fn (Builder $aq) => $workstation->scopeAppointments($aq),
            ))
            ->selectRaw('appointment_id, MIN(paid_at) as first_paid_at')
            ->groupBy('appointment_id')
            ->havingRaw('MIN(paid_at) BETWEEN ? AND ?', [$fromUtc, $toUtc])
            ->pluck('first_paid_at', 'appointment_id')
            ->all();

        $earnedApptIds = array_keys($firstPaidRows);

        // Unified appointment query on same basis: period appointment dates OR payments in period
        $appointments = Appointment::query()
            ->leftJoin('doctors', 'doctors.id', '=', 'appointments.doctor_id')
            ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
            ->where('appointments.status', '!=', AppointmentStatus::Cancelled->value)
            ->when($workstation !== null, fn (Builder $q) => $workstation->scopeAppointments($q))
            ->where(function ($q) use ($fromDate, $toDate, $paidApptIdsInRange, $earnedApptIds): void {
                $q->whereBetween('appointments.appointment_date', [$fromDate, $toDate]);
                $extraIds = array_values(array_unique(array_merge($paidApptIdsInRange, $earnedApptIds)));
                if (! empty($extraIds)) {
                    $q->orWhereIn('appointments.id', $extraIds);
                }
            })
            ->get([
                'appointments.id',
                'appointments.doctor_id',
                'appointments.appointment_date',
                'appointments.slot_time',
                'appointments.total_piasters',
                'appointments.paid_piasters',
                'appointments.consultation_doctor_share_piasters',
                'appointments.doctor_share_piasters',
                'appointments.center_share_piasters',
                'doctors.name as doctor_name',
                'specialties.name as specialty_name',
            ]);

        $expenses = Expense::query()
            ->where('category', '!=', ExpenseCategory::EmployeeAdvance->value)
            ->whereBetween('expense_date', [$fromDate, $toDate])
            ->when($workstation !== null, function (Builder $q) use ($workstation, $wsUserIds): void {
                $q->where(function (Builder $sub) use ($workstation, $wsUserIds): void {
                    $sub->whereHas('appointment', fn (Builder $aq) => $workstation->scopeAppointments($aq));
                    if (! empty($wsUserIds)) {
                        $sub->orWhere(function (Builder $manual) use ($wsUserIds): void {
                            $manual->whereNull('appointment_id')->whereIn('recorded_by', $wsUserIds);
                        });
                    }
                });
            })
            ->get(['category', 'amount_piasters', 'expense_date', 'created_at']);

        $partnerTxs = DentalLabTransaction::query()
            ->join('dental_labs', 'dental_labs.id', '=', 'dental_lab_transactions.dental_lab_id')
            ->leftJoin('doctors', 'doctors.id', '=', 'dental_lab_transactions.doctor_id')
            ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
            ->whereBetween('dental_lab_transactions.occurred_at', [$fromUtc, $toUtc])
            ->when($workstation !== null, function (Builder $q) use ($workstation, $wsSpecialtyIds, $wsUserIds): void {
                $q->where(function (Builder $sub) use ($workstation, $wsSpecialtyIds, $wsUserIds): void {
                    $sub->whereHas('appointment', fn (Builder $aq) => $workstation->scopeAppointments($aq));
                    if (! empty($wsSpecialtyIds)) {
                        $sub->orWhere(function (Builder $docSub) use ($wsSpecialtyIds): void {
                            $docSub->whereNull('dental_lab_transactions.appointment_id')
                                ->whereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $wsSpecialtyIds));
                        });
                    }
                    if ($workstation->allow_lab) {
                        $sub->orWhere(function (Builder $labSub): void {
                            $labSub->whereNull('dental_lab_transactions.appointment_id')
                                ->where('dental_labs.kind', PartnerKind::ExternalLab->value);
                        });
                    }
                    if (! empty($wsUserIds)) {
                        $sub->orWhere(function (Builder $userSub) use ($wsUserIds): void {
                            $userSub->whereNull('dental_lab_transactions.appointment_id')
                                ->whereNull('dental_lab_transactions.doctor_id')
                                ->whereIn('dental_lab_transactions.recorded_by', $wsUserIds);
                        });
                    }
                });
            })
            ->get([
                'dental_labs.id as lab_id',
                'dental_labs.kind as partner_kind',
                'dental_lab_transactions.kind as tx_kind',
                'dental_lab_transactions.amount_piasters',
                'dental_lab_transactions.occurred_at',
                'dental_lab_transactions.doctor_id',
                'doctors.name as doctor_name',
                'specialties.name as specialty_name',
            ]);

        $salaryPays = EmployeePayroll::query()
            ->where('status', PayrollStatus::Paid->value)
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->when($workstation !== null, function (Builder $q) use ($wsUserIds): void {
                if (empty($wsUserIds)) {
                    $q->whereRaw('1 = 0');

                    return;
                }
                $q->where(function (Builder $sub) use ($wsUserIds): void {
                    $sub->whereIn('paid_by', $wsUserIds)
                        ->orWhereHas('employee', fn (Builder $eq) => $eq->whereIn('user_id', $wsUserIds));
                });
            })
            ->get(['net_salary_piasters', 'paid_at']);

        $adjustments = EmployeeAdjustment::query()
            ->whereBetween('occurred_on', [$fromDate, $toDate])
            ->when($workstation !== null, function (Builder $q) use ($wsUserIds): void {
                if (empty($wsUserIds)) {
                    $q->whereRaw('1 = 0');

                    return;
                }
                $q->where(function (Builder $sub) use ($wsUserIds): void {
                    $sub->whereIn('recorded_by', $wsUserIds)
                        ->orWhereHas('employee', fn (Builder $eq) => $eq->whereIn('user_id', $wsUserIds));
                });
            })
            ->get(['kind', 'amount_piasters', 'occurred_on', 'created_at']);

        // Nurse earnings earned when the associated appointment has paid_piasters > 0
        $nurseEarnings = ! empty($earnedApptIds)
            ? StaffEarning::query()
                ->whereIn('appointment_id', $earnedApptIds)
                ->whereHas('appointment', fn ($q) => $q
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->where('paid_piasters', '>', 0))
                ->get(['appointment_id', 'amount_piasters', 'earned_at'])
            : collect();

        $resolveApptEarnedShift = function (object $appt) use ($firstPaidRows): ?WorkShift {
            if ((int) $appt->paid_piasters <= 0) {
                return null;
            }
            $firstPaidAt = $firstPaidRows[$appt->id] ?? null;
            if ($firstPaidAt === null) {
                return null;
            }

            return WorkShift::fromCarbon(Carbon::parse($firstPaidAt));
        };

        $resolveApptBucketShift = function (object $appt) use ($firstPaidRows): WorkShift {
            $firstPaidAt = $firstPaidRows[$appt->id] ?? null;
            if ($firstPaidAt !== null) {
                return WorkShift::fromCarbon(Carbon::parse($firstPaidAt));
            }

            return WorkShift::fromSlotTime($appt->slot_time);
        };

        // Build per-shift breakdown across all 3 eight-hour shifts + daily/period total
        $shiftsData = [];
        foreach (WorkShift::cases() as $s) {
            $shiftsData[$s->value] = [
                'key' => $s->value,
                'label' => $s->shortLabel(),
                'time_range' => $s->timeRangeLabel(),
                'appointments_count' => 0,
                'invoiced_total_piasters' => 0,
                'uncollected_piasters' => 0,
                'collected_total_piasters' => 0,
                'cash_piasters' => 0,
                'non_cash_piasters' => 0,
                'expenses_piasters' => 0,
                'partner_payments_piasters' => 0,
                'payroll_outflows_piasters' => 0,
                'nurse_earnings_piasters' => 0,
                'doctor_share_piasters' => 0,
                'center_share_piasters' => 0,
                'total_outflows_piasters' => 0,
                'net_piasters' => 0,
            ];
        }

        foreach ($payments as $p) {
            $sKey = WorkShift::fromCarbon($p->paid_at)->value;
            $signed = ($p->kind === PaymentKind::Refund ? -1 : 1) * $p->amount_piasters;
            $shiftsData[$sKey]['collected_total_piasters'] += $signed;
            if ($p->method === PaymentMethod::Cash) {
                $shiftsData[$sKey]['cash_piasters'] += $signed;
            } else {
                $shiftsData[$sKey]['non_cash_piasters'] += $signed;
            }
        }

        $earnedEvents = app(CommissionCalculator::class)->computePaymentEarnedEvents(
            $payments,
            $priorPaidByAppt,
            $appointments->keyBy('id')->all(),
        );

        foreach ($appointments as $appt) {
            $sKey = $resolveApptBucketShift($appt)->value;
            $shiftsData[$sKey]['appointments_count']++;
            $shiftsData[$sKey]['invoiced_total_piasters'] += (int) $appt->total_piasters;
            $shiftsData[$sKey]['uncollected_piasters'] += max(0, (int) ($appt->total_piasters - $appt->paid_piasters));
        }

        foreach ($earnedEvents as $ev) {
            if ($ev['appointment']->doctor_id === null) {
                continue;
            }
            $sKey = $ev['shift']->value;
            $shiftsData[$sKey]['doctor_share_piasters'] += $ev['doctor_delta'];
            $shiftsData[$sKey]['center_share_piasters'] += $ev['center_delta'];
        }

        foreach ($expenses as $ex) {
            $sKey = WorkShift::fromDateAndCreatedAt($ex->expense_date, $ex->created_at)->value;
            $shiftsData[$sKey]['expenses_piasters'] += (int) $ex->amount_piasters;
        }

        foreach ($partnerTxs as $tx) {
            $txKind = $tx->tx_kind instanceof DentalLabTransactionKind
                ? $tx->tx_kind
                : DentalLabTransactionKind::from((string) $tx->tx_kind);
            if ($txKind === DentalLabTransactionKind::Payment) {
                $sKey = WorkShift::fromCarbon(Carbon::parse($tx->occurred_at))->value;
                $amount = (int) $tx->amount_piasters;
                $shiftsData[$sKey]['partner_payments_piasters'] += $amount;

                if ($tx->doctor_id !== null) {
                    $pKind = $tx->partner_kind instanceof PartnerKind
                        ? $tx->partner_kind
                        : PartnerKind::from((string) $tx->partner_kind);
                    $deduction = $pKind->doctorDeductionPiasters($amount);
                    $shiftsData[$sKey]['doctor_share_piasters'] -= $deduction;
                    $shiftsData[$sKey]['center_share_piasters'] -= ($amount - $deduction);
                }
            }
        }

        foreach ($salaryPays as $sp) {
            if ($sp->paid_at) {
                $sKey = WorkShift::fromCarbon($sp->paid_at)->value;
                $shiftsData[$sKey]['payroll_outflows_piasters'] += (int) $sp->net_salary_piasters;
            }
        }

        foreach ($adjustments as $adj) {
            if ($adj->kind === AdjustmentKind::Advance) {
                $sKey = WorkShift::fromDateAndCreatedAt($adj->occurred_on, $adj->created_at)->value;
                $shiftsData[$sKey]['payroll_outflows_piasters'] += (int) $adj->amount_piasters;
            }
        }

        foreach ($nurseEarnings as $ne) {
            $paidAt = $firstPaidRows[$ne->appointment_id] ?? null;
            $sKey = $paidAt ? WorkShift::fromCarbon(Carbon::parse($paidAt))->value : WorkShift::fromCarbon($ne->earned_at)->value;
            $shiftsData[$sKey]['nurse_earnings_piasters'] += (int) $ne->amount_piasters;
        }

        $shiftTotalRow = [
            'appointments_count' => 0,
            'invoiced_total_piasters' => 0,
            'uncollected_piasters' => 0,
            'collected_total_piasters' => 0,
            'cash_piasters' => 0,
            'non_cash_piasters' => 0,
            'expenses_piasters' => 0,
            'partner_payments_piasters' => 0,
            'payroll_outflows_piasters' => 0,
            'nurse_earnings_piasters' => 0,
            'doctor_share_piasters' => 0,
            'center_share_piasters' => 0,
            'total_outflows_piasters' => 0,
            'net_piasters' => 0,
        ];

        foreach ($shiftsData as &$row) {
            $row['total_outflows_piasters'] = $row['expenses_piasters']
                + $row['partner_payments_piasters']
                + $row['payroll_outflows_piasters']
                + $row['nurse_earnings_piasters']
                + $row['doctor_share_piasters'];
            $row['net_piasters'] = $row['collected_total_piasters'] - $row['total_outflows_piasters'];

            foreach ($shiftTotalRow as $k => $_) {
                $shiftTotalRow[$k] += $row[$k];
            }
        }
        unset($row);

        // Apply optional shift filter for main report sections
        $filteredPayments = $shift === null
            ? $payments
            : $payments->filter(fn (Payment $p): bool => WorkShift::fromCarbon($p->paid_at) === $shift);

        $filteredAppointments = $shift === null
            ? $appointments
            : $appointments->filter(fn ($a): bool => $resolveApptBucketShift($a) === $shift);

        $filteredExpenses = $shift === null
            ? $expenses
            : $expenses->filter(fn (Expense $e): bool => WorkShift::fromDateAndCreatedAt($e->expense_date, $e->created_at) === $shift);

        $filteredPartnerTxs = $shift === null
            ? $partnerTxs
            : $partnerTxs->filter(fn ($tx): bool => WorkShift::fromCarbon(Carbon::parse($tx->occurred_at)) === $shift);

        $filteredSalaryPays = $shift === null
            ? $salaryPays
            : $salaryPays->filter(fn (EmployeePayroll $sp): bool => $sp->paid_at !== null && WorkShift::fromCarbon($sp->paid_at) === $shift);

        $filteredAdjustments = $shift === null
            ? $adjustments
            : $adjustments->filter(fn (EmployeeAdjustment $a): bool => WorkShift::fromDateAndCreatedAt($a->occurred_on, $a->created_at) === $shift);

        $filteredNurseEarnings = $shift === null
            ? $nurseEarnings
            : $nurseEarnings->filter(function ($ne) use ($firstPaidRows, $shift): bool {
                $paidAt = $firstPaidRows[$ne->appointment_id] ?? null;
                $s = $paidAt ? WorkShift::fromCarbon(Carbon::parse($paidAt)) : WorkShift::fromCarbon($ne->earned_at);

                return $s === $shift;
            });

        // 1. Income (Cash basis: collected payments - refunds in range; invoiced/uncollected on same appointment basis)
        $paymentByMethod = [];
        foreach ($filteredPayments as $p) {
            $mKey = $p->method instanceof PaymentMethod ? $p->method->value : (string) $p->method;
            $sign = $p->kind === PaymentKind::Refund ? -1 : 1;
            $paymentByMethod[$mKey] = ($paymentByMethod[$mKey] ?? 0) + ($sign * $p->amount_piasters);
        }

        $byMethod = [];
        $collectedTotal = 0;
        foreach (PaymentMethod::cases() as $method) {
            $val = (int) ($paymentByMethod[$method->value] ?? 0);
            $byMethod[$method->value] = [
                'label' => $method->getLabel(),
                'amount_piasters' => $val,
            ];
            $collectedTotal += $val;
        }

        $invoicedTotal = (int) $filteredAppointments->sum('total_piasters');
        $invoicedPaidTotal = (int) $filteredAppointments->sum('paid_piasters');
        $uncollectedTotal = max(0, $invoicedTotal - $invoicedPaidTotal);

        // 2. Expenses & Supplies (includes automatic emergency supplies recorded as Expense)
        $expenseByCat = [];
        foreach ($filteredExpenses as $ex) {
            $cKey = $ex->category instanceof ExpenseCategory ? $ex->category->value : (string) $ex->category;
            $expenseByCat[$cKey] = ($expenseByCat[$cKey] ?? 0) + (int) $ex->amount_piasters;
        }

        $byCategory = [];
        $totalExpenses = 0;
        foreach (ExpenseCategory::cases() as $cat) {
            if ($cat === ExpenseCategory::EmployeeAdvance) {
                continue;
            }
            $val = (int) ($expenseByCat[$cat->value] ?? 0);
            $byCategory[$cat->value] = [
                'label' => $cat->getLabel(),
                'amount_piasters' => $val,
            ];
            $totalExpenses += $val;
        }
        $suppliesPiasters = $byCategory[ExpenseCategory::Supplies->value]['amount_piasters'];
        $otherExpensesPiasters = $totalExpenses - $suppliesPiasters;

        // 3. Partners (Prosthetic Companies & External Labs)
        $partnerPeriodRows = [];
        foreach ($filteredPartnerTxs as $tx) {
            $labId = (int) $tx->lab_id;
            $pKind = $tx->partner_kind instanceof PartnerKind ? $tx->partner_kind->value : (string) $tx->partner_kind;
            $txKind = $tx->tx_kind instanceof DentalLabTransactionKind
                ? $tx->tx_kind
                : DentalLabTransactionKind::from((string) $tx->tx_kind);

            $partnerPeriodRows[$labId] ??= [
                'partner_kind' => $pKind,
                'billed_piasters' => 0,
                'paid_piasters' => 0,
            ];

            if ($txKind === DentalLabTransactionKind::Charge) {
                $partnerPeriodRows[$labId]['billed_piasters'] += (int) $tx->amount_piasters;
            } elseif ($txKind === DentalLabTransactionKind::Reversal) {
                $partnerPeriodRows[$labId]['billed_piasters'] -= (int) $tx->amount_piasters;
            } elseif ($txKind === DentalLabTransactionKind::Payment) {
                $partnerPeriodRows[$labId]['paid_piasters'] += (int) $tx->amount_piasters;
            }
        }

        $prostheticBilled = 0;
        $prostheticPaid = 0;
        $externalLabBilled = 0;
        $externalLabPaid = 0;

        foreach ($partnerPeriodRows as $row) {
            if ($row['partner_kind'] === PartnerKind::ExternalLab->value) {
                $externalLabBilled += $row['billed_piasters'];
                $externalLabPaid += $row['paid_piasters'];
            } else {
                $prostheticBilled += $row['billed_piasters'];
                $prostheticPaid += $row['paid_piasters'];
            }
        }

        $partnersList = DentalLab::query()
            ->orderBy('kind')
            ->orderBy('name')
            ->get()
            ->map(function (DentalLab $lab) use ($partnerPeriodRows): array {
                $period = $partnerPeriodRows[$lab->id] ?? null;

                return [
                    'id' => $lab->id,
                    'name' => $lab->name,
                    'kind' => $lab->kind,
                    'period_billed_piasters' => (int) ($period['billed_piasters'] ?? 0),
                    'period_paid_piasters' => (int) ($period['paid_piasters'] ?? 0),
                    'total_billed_piasters' => $lab->total_billed_piasters,
                    'total_paid_piasters' => $lab->total_paid_piasters,
                    'balance_piasters' => $lab->balance_piasters,
                ];
            })
            ->all();

        // 4. Doctors' Shares (Earned proportionally as payments are collected)
        $doctorBuckets = [];
        $doctorApptIds = [];
        foreach ($earnedEvents as $ev) {
            if ($shift !== null && $ev['shift'] !== $shift) {
                continue;
            }

            $appt = $ev['appointment'];
            if ($appt->doctor_id === null) {
                continue;
            }

            $docId = (int) $appt->doctor_id;
            $doctorBuckets[$docId] ??= [
                'doctor_id' => $docId,
                'doctor_name' => $appt->doctor_name,
                'specialty_name' => $appt->specialty_name ?? '—',
                'cases_count' => 0,
                'consult_doc_piasters' => 0,
                'procedure_doc_piasters' => 0,
                'total_doc_piasters' => 0,
                'total_center_piasters' => 0,
            ];

            if (! isset($doctorApptIds[$docId][$appt->id])) {
                $doctorApptIds[$docId][$appt->id] = true;
                $doctorBuckets[$docId]['cases_count']++;
            }

            $doctorBuckets[$docId]['consult_doc_piasters'] += $ev['consult_doctor_delta'];
            $doctorBuckets[$docId]['procedure_doc_piasters'] += ($ev['doctor_delta'] - $ev['consult_doctor_delta']);
            $doctorBuckets[$docId]['total_doc_piasters'] += $ev['doctor_delta'];
            $doctorBuckets[$docId]['total_center_piasters'] += $ev['center_delta'];
        }

        // Deduct partner payments recorded for a doctor:
        // - ExternalLab: 25% from doctor, 75% from center
        // - Prosthetic: 100% from doctor, 0% from center
        foreach ($filteredPartnerTxs as $tx) {
            $txKind = $tx->tx_kind instanceof DentalLabTransactionKind
                ? $tx->tx_kind
                : DentalLabTransactionKind::from((string) $tx->tx_kind);

            if ($txKind !== DentalLabTransactionKind::Payment || $tx->doctor_id === null) {
                continue;
            }

            $docId = (int) $tx->doctor_id;
            $doctorBuckets[$docId] ??= [
                'doctor_id' => $docId,
                'doctor_name' => $tx->doctor_name,
                'specialty_name' => $tx->specialty_name ?? '—',
                'cases_count' => 0,
                'consult_doc_piasters' => 0,
                'procedure_doc_piasters' => 0,
                'total_doc_piasters' => 0,
                'total_center_piasters' => 0,
            ];

            $amount = (int) $tx->amount_piasters;
            $pKind = $tx->partner_kind instanceof PartnerKind
                ? $tx->partner_kind
                : PartnerKind::from((string) $tx->partner_kind);
            $deduction = $pKind->doctorDeductionPiasters($amount);

            $doctorBuckets[$docId]['procedure_doc_piasters'] -= $deduction;
            $doctorBuckets[$docId]['total_doc_piasters'] -= $deduction;
            $doctorBuckets[$docId]['total_center_piasters'] -= ($amount - $deduction);
        }

        $doctorRows = collect($doctorBuckets)
            ->sortByDesc('total_doc_piasters')
            ->values()
            ->all();

        $totalDoctorShare = (int) collect($doctorRows)->sum('total_doc_piasters');
        $totalCenterShare = (int) collect($doctorRows)->sum('total_center_piasters');

        // 5. Salaries, Advances & Nurse Earnings
        $salariesPaid = (int) $filteredSalaryPays->sum('net_salary_piasters');
        $totalNurseEarnings = (int) $filteredNurseEarnings->sum('amount_piasters');

        $advancesPiasters = 0;
        $penaltiesPiasters = 0;
        $bonusesPiasters = 0;
        foreach ($filteredAdjustments as $adj) {
            if ($adj->kind === AdjustmentKind::Advance) {
                $advancesPiasters += (int) $adj->amount_piasters;
            } elseif ($adj->kind === AdjustmentKind::Penalty) {
                $penaltiesPiasters += (int) $adj->amount_piasters;
            } elseif ($adj->kind === AdjustmentKind::Bonus) {
                $bonusesPiasters += (int) $adj->amount_piasters;
            }
        }

        // 6. Cash Net Summary
        $totalOutflows = $totalExpenses
            + $prostheticPaid
            + $externalLabPaid
            + $salariesPaid
            + $advancesPiasters
            + $totalNurseEarnings
            + $totalDoctorShare;

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'shift' => $shift?->value ?? 'all',
            'workstation_id' => $workstation?->id,
            'workstation_label' => $workstation?->displayLabel() ?? 'كل السيستم (جميع الأجهزة)',
            'shifts' => [
                'is_single_day' => $fromAt->isSameDay($toAt),
                'items' => $shiftsData,
                'total' => $shiftTotalRow,
            ],
            'income' => [
                'collected_total_piasters' => $collectedTotal,
                'invoiced_total_piasters' => $invoicedTotal,
                'invoiced_paid_piasters' => $invoicedPaidTotal,
                'uncollected_piasters' => $uncollectedTotal,
                'by_method' => $byMethod,
            ],
            'expenses' => [
                'supplies_piasters' => $suppliesPiasters,
                'other_expenses_piasters' => $otherExpensesPiasters,
                'total_expenses_piasters' => $totalExpenses,
                'by_category' => $byCategory,
            ],
            'partners' => [
                'prosthetic_billed_piasters' => $prostheticBilled,
                'prosthetic_paid_piasters' => $prostheticPaid,
                'external_lab_billed_piasters' => $externalLabBilled,
                'external_lab_paid_piasters' => $externalLabPaid,
                'list' => $partnersList,
            ],
            'doctors' => [
                'total_doctor_share_piasters' => $totalDoctorShare,
                'total_center_share_piasters' => $totalCenterShare,
                'breakdown' => $doctorRows,
            ],
            'payroll' => [
                'salaries_paid_piasters' => $salariesPaid,
                'advances_piasters' => $advancesPiasters,
                'penalties_piasters' => $penaltiesPiasters,
                'bonuses_piasters' => $bonusesPiasters,
                'nurse_earnings_piasters' => $totalNurseEarnings,
            ],
            'net' => [
                'total_outflows_piasters' => $totalOutflows,
                'net_after_all_piasters' => $collectedTotal - $totalOutflows,
            ],
            'series' => $this->buildSeries(
                $fromAt,
                $toAt,
                $filteredPayments,
                $filteredExpenses,
                $filteredPartnerTxs,
                $filteredSalaryPays,
            ),
        ];
    }

    /**
     * @return array<int, array{label: string, income_piasters: int, outflows_piasters: int}>
     */
    private function buildSeries(
        Carbon $fromAt,
        Carbon $toAt,
        Collection $payments,
        Collection $expenses,
        Collection $partnerPays,
        Collection $salaryPays,
    ): array {
        if ($fromAt->isSameDay($toAt)) {
            $buckets = [
                ['label' => '12 ص', 'start' => 0, 'end' => 3, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '04 ص', 'start' => 4, 'end' => 7, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '08 ص', 'start' => 8, 'end' => 11, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '12 م', 'start' => 12, 'end' => 15, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '04 م', 'start' => 16, 'end' => 19, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '08 م', 'start' => 20, 'end' => 23, 'income_piasters' => 0, 'outflows_piasters' => 0],
            ];

            $findBucket = function (int $hour) use (&$buckets): int {
                foreach ($buckets as $i => $b) {
                    if ($hour >= $b['start'] && $hour <= $b['end']) {
                        return $i;
                    }
                }

                return 0;
            };

            foreach ($payments as $p) {
                $h = $p->paid_at->copy()->setTimezone('Africa/Cairo')->hour;
                $idx = $findBucket($h);
                $sign = $p->kind === PaymentKind::Refund ? -1 : 1;
                $buckets[$idx]['income_piasters'] += $sign * $p->amount_piasters;
            }

            foreach ($partnerPays as $pp) {
                $txKind = $pp->tx_kind instanceof DentalLabTransactionKind
                    ? $pp->tx_kind
                    : DentalLabTransactionKind::from((string) $pp->tx_kind);
                if ($txKind !== DentalLabTransactionKind::Payment) {
                    continue;
                }
                $h = Carbon::parse($pp->occurred_at)->setTimezone('Africa/Cairo')->hour;
                $buckets[$findBucket($h)]['outflows_piasters'] += (int) $pp->amount_piasters;
            }

            foreach ($salaryPays as $sp) {
                if ($sp->paid_at) {
                    $h = $sp->paid_at->copy()->setTimezone('Africa/Cairo')->hour;
                    $buckets[$findBucket($h)]['outflows_piasters'] += (int) $sp->net_salary_piasters;
                }
            }

            foreach ($expenses as $ex) {
                $shift = WorkShift::fromDateAndCreatedAt($ex->expense_date, $ex->created_at);
                $h = $ex->created_at && $ex->created_at->copy()->setTimezone('Africa/Cairo')->toDateString() === $ex->expense_date->toDateString()
                    ? $ex->created_at->copy()->setTimezone('Africa/Cairo')->hour
                    : (int) substr($shift->slotTimeBounds()[0], 0, 2);
                $buckets[$findBucket($h)]['outflows_piasters'] += (int) $ex->amount_piasters;
            }

            return array_map(fn ($b) => [
                'label' => $b['label'],
                'income_piasters' => max(0, $b['income_piasters']),
                'outflows_piasters' => max(0, $b['outflows_piasters']),
            ], $buckets);
        }

        $days = [];
        $cursor = $fromAt->copy()->startOfDay();
        $end = $toAt->copy()->startOfDay();
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $days[$key] = [
                'label' => $cursor->format('d/m'),
                'income_piasters' => 0,
                'outflows_piasters' => 0,
            ];
            $cursor->addDay();
        }

        foreach ($payments as $p) {
            $key = $p->paid_at->copy()->setTimezone('Africa/Cairo')->toDateString();
            if (isset($days[$key])) {
                $sign = $p->kind === PaymentKind::Refund ? -1 : 1;
                $days[$key]['income_piasters'] += $sign * $p->amount_piasters;
            }
        }

        foreach ($expenses as $ex) {
            $key = $ex->expense_date->toDateString();
            if (isset($days[$key])) {
                $days[$key]['outflows_piasters'] += (int) $ex->amount_piasters;
            }
        }

        foreach ($partnerPays as $pp) {
            $txKind = $pp->tx_kind instanceof DentalLabTransactionKind
                ? $pp->tx_kind
                : DentalLabTransactionKind::from((string) $pp->tx_kind);
            if ($txKind !== DentalLabTransactionKind::Payment) {
                continue;
            }
            $key = Carbon::parse($pp->occurred_at)->setTimezone('Africa/Cairo')->toDateString();
            if (isset($days[$key])) {
                $days[$key]['outflows_piasters'] += (int) $pp->amount_piasters;
            }
        }

        foreach ($salaryPays as $sp) {
            if ($sp->paid_at) {
                $key = $sp->paid_at->copy()->setTimezone('Africa/Cairo')->toDateString();
                if (isset($days[$key])) {
                    $days[$key]['outflows_piasters'] += (int) $sp->net_salary_piasters;
                }
            }
        }

        return array_values(array_map(fn ($d) => [
            'label' => $d['label'],
            'income_piasters' => max(0, $d['income_piasters']),
            'outflows_piasters' => max(0, $d['outflows_piasters']),
        ], $days));
    }
}
