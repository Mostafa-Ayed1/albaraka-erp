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
use App\Enums\SupplyCompanyTransactionKind;
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\DentalLabTransaction;
use App\Models\EmployeeAdjustment;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\StaffEarning;
use App\Models\SupplyCompany;
use App\Models\SupplyCompanyTransaction;
use App\Models\User;
use App\Models\Workstation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinancialReportService
{
    public function summarize(Carbon|string $from, Carbon|string $to, ?Workstation $workstation = null, ?User $staffUser = null): array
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
        $allPeriodPayments = Payment::query()
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->when($workstation !== null, fn (Builder $q) => $q->whereHas(
                'appointment',
                fn (Builder $aq) => $workstation->scopeAppointments($aq),
            ))
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get(['appointment_id', 'kind', 'method', 'amount_piasters', 'paid_at', 'received_by']);

        $payments = $staffUser !== null
            ? $allPeriodPayments->filter(fn (Payment $p): bool => (int) $p->received_by === (int) $staffUser->id)->values()
            : $allPeriodPayments;

        $paidApptIdsInRange = $payments->pluck('appointment_id')->unique()->filter()->values()->all();
        $eventApptIdsInRange = $allPeriodPayments->pluck('appointment_id')->unique()->filter()->values()->all();

        // Cumulative paid strictly before period start per appointment (for proportional earning across partial payments)
        $priorPaidByAppt = ! empty($eventApptIdsInRange)
            ? Payment::query()
                ->whereIn('appointment_id', $eventApptIdsInRange)
                ->where('paid_at', '<', $fromUtc)
                ->selectRaw('appointment_id, GREATEST(0, COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0)) as prior_paid', [PaymentKind::Payment->value])
                ->groupBy('appointment_id')
                ->pluck('prior_paid', 'appointment_id')
                ->map(fn ($v): int => (int) $v)
                ->all()
            : [];

        // First payment timestamp per paid appointment (for nurse earnings attribution)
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
            ->when($staffUser !== null, function (Builder $q) use ($staffUser, $paidApptIdsInRange): void {
                $q->where(function (Builder $sub) use ($staffUser, $paidApptIdsInRange): void {
                    $sub->where('appointments.confirmed_by', $staffUser->id);
                    if (! empty($paidApptIdsInRange)) {
                        $sub->orWhereIn('appointments.id', $paidApptIdsInRange);
                    }
                });
            })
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
            ->when($staffUser !== null, fn (Builder $q) => $q->where('recorded_by', $staffUser->id))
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
            ->when($staffUser !== null, fn (Builder $q) => $q->where('dental_lab_transactions.recorded_by', $staffUser->id))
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
            ->when($staffUser !== null, fn (Builder $q) => $q->where('paid_by', $staffUser->id))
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
            ->when($staffUser !== null, fn (Builder $q) => $q->where('recorded_by', $staffUser->id))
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
                ->when($staffUser !== null, fn (Builder $q) => $q->where('recorded_by', $staffUser->id))
                ->whereHas('appointment', fn ($q) => $q
                    ->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->where('paid_piasters', '>', 0))
                ->get(['appointment_id', 'amount_piasters', 'earned_at'])
            : collect();

        $eventAppointments = ! empty($eventApptIdsInRange)
            ? ($staffUser !== null
                ? Appointment::query()
                    ->leftJoin('doctors', 'doctors.id', '=', 'appointments.doctor_id')
                    ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
                    ->whereIn('appointments.id', $eventApptIdsInRange)
                    ->where('appointments.status', '!=', AppointmentStatus::Cancelled->value)
                    ->when($workstation !== null, fn (Builder $q) => $workstation->scopeAppointments($q))
                    ->get([
                        'appointments.id',
                        'appointments.doctor_id',
                        'appointments.total_piasters',
                        'appointments.consultation_doctor_share_piasters',
                        'appointments.doctor_share_piasters',
                        'appointments.center_share_piasters',
                        'doctors.name as doctor_name',
                        'specialties.name as specialty_name',
                    ])
                    ->keyBy('id')
                    ->all()
                : $appointments->keyBy('id')->all())
            : [];

        $earnedEvents = app(CommissionCalculator::class)->computePaymentEarnedEvents(
            $allPeriodPayments,
            $priorPaidByAppt,
            $eventAppointments,
            $staffUser?->id,
        );

        // 1. Income (Cash basis: collected payments - refunds in range; invoiced/uncollected on same appointment basis)
        $paymentByMethod = [];
        foreach ($payments as $p) {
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

        $invoicedTotal = (int) $appointments->sum('total_piasters');
        $invoicedPaidTotal = (int) $appointments->sum('paid_piasters');
        $uncollectedTotal = max(0, $invoicedTotal - $invoicedPaidTotal);

        // 2. Expenses & Supplies (includes automatic emergency supplies recorded as Expense)
        $expenseByCat = [];
        foreach ($expenses as $ex) {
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
        foreach ($partnerTxs as $tx) {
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

        // 3b. Supply Companies (period purchases & payments; payments are already counted in expenses.supplies_piasters)
        $supplyPeriodTxs = SupplyCompanyTransaction::query()
            ->whereBetween('occurred_at', [$fromUtc, $toUtc])
            ->when($staffUser !== null, fn (Builder $q) => $q->where('recorded_by', $staffUser->id))
            ->when($workstation !== null, function (Builder $q) use ($wsUserIds): void {
                if (empty($wsUserIds)) {
                    $q->whereRaw('1 = 0');

                    return;
                }
                $q->whereIn('recorded_by', $wsUserIds);
            })
            ->get(['supply_company_id', 'kind', 'amount_piasters']);

        $supplyPeriodRows = [];
        foreach ($supplyPeriodTxs as $stx) {
            $cid = (int) $stx->supply_company_id;
            $sKind = $stx->kind instanceof SupplyCompanyTransactionKind
                ? $stx->kind
                : SupplyCompanyTransactionKind::from((string) $stx->kind);
            $supplyPeriodRows[$cid] ??= [
                'billed_piasters' => 0,
                'paid_piasters' => 0,
            ];
            if ($sKind === SupplyCompanyTransactionKind::Charge) {
                $supplyPeriodRows[$cid]['billed_piasters'] += (int) $stx->amount_piasters;
            } elseif ($sKind === SupplyCompanyTransactionKind::Reversal) {
                $supplyPeriodRows[$cid]['billed_piasters'] -= (int) $stx->amount_piasters;
            } elseif ($sKind === SupplyCompanyTransactionKind::Payment) {
                $supplyPeriodRows[$cid]['paid_piasters'] += (int) $stx->amount_piasters;
            }
        }

        $supplyCompaniesList = SupplyCompany::query()
            ->orderBy('name')
            ->get()
            ->map(function (SupplyCompany $company) use ($supplyPeriodRows): array {
                $period = $supplyPeriodRows[$company->id] ?? null;

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'period_billed_piasters' => (int) ($period['billed_piasters'] ?? 0),
                    'period_paid_piasters' => (int) ($period['paid_piasters'] ?? 0),
                    'total_billed_piasters' => $company->total_billed_piasters,
                    'total_paid_piasters' => $company->total_paid_piasters,
                    'balance_piasters' => $company->balance_piasters,
                ];
            })
            ->all();

        // 4. Doctors' Shares (Earned proportionally as payments are collected)
        $doctorBuckets = [];
        $doctorApptIds = [];
        foreach ($earnedEvents as $ev) {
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
        // - Prosthetic: already deducted on the invoice net before commission split, so 0 deduction when paid later
        foreach ($partnerTxs as $tx) {
            $txKind = $tx->tx_kind instanceof DentalLabTransactionKind
                ? $tx->tx_kind
                : DentalLabTransactionKind::from((string) $tx->tx_kind);

            if ($txKind !== DentalLabTransactionKind::Payment || $tx->doctor_id === null) {
                continue;
            }

            $pKind = $tx->partner_kind instanceof PartnerKind
                ? $tx->partner_kind
                : PartnerKind::from((string) $tx->partner_kind);
            if ($pKind !== PartnerKind::ExternalLab) {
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
        $salariesPaid = (int) $salaryPays->sum('net_salary_piasters');
        $totalNurseEarnings = (int) $nurseEarnings->sum('amount_piasters');

        $advancesPiasters = 0;
        $penaltiesPiasters = 0;
        $bonusesPiasters = 0;
        foreach ($adjustments as $adj) {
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
            'workstation_id' => $workstation?->id,
            'workstation_label' => $workstation?->displayLabel() ?? 'كل السيستم (جميع الأجهزة)',
            'user_id' => $staffUser?->id,
            'user_label' => $staffUser?->name ?? 'كل المستخدمين',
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
            'supply_companies' => [
                'list' => $supplyCompaniesList,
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
                $payments,
                $expenses,
                $partnerTxs,
                $salaryPays,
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
                $h = $ex->created_at && $ex->created_at->copy()->setTimezone('Africa/Cairo')->toDateString() === $ex->expense_date->toDateString()
                    ? $ex->created_at->copy()->setTimezone('Africa/Cairo')->hour
                    : 12;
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
