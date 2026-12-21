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
use App\Models\Appointment;
use App\Models\DentalLab;
use App\Models\DentalLabTransaction;
use App\Models\EmployeeAdjustment;
use App\Models\EmployeePayroll;
use App\Models\Expense;
use App\Models\Payment;
use Carbon\Carbon;

class FinancialReportService
{
    public function summarize(Carbon|string $from, Carbon|string $to): array
    {
        $fromAt = ($from instanceof Carbon ? $from->copy() : Carbon::parse($from, 'Africa/Cairo'))
            ->setTimezone('Africa/Cairo')
            ->startOfDay();
        $toAt = ($to instanceof Carbon ? $to->copy() : Carbon::parse($to, 'Africa/Cairo'))
            ->setTimezone('Africa/Cairo')
            ->endOfDay();

        $fromDate = $fromAt->toDateString();
        $toDate = $toAt->toDateString();

        // 1. Income (collected payments - refunds in range)
        $paymentRows = Payment::query()
            ->whereBetween('paid_at', [$fromAt->copy()->utc(), $toAt->copy()->utc()])
            ->selectRaw(
                'method, COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net_piasters',
                [PaymentKind::Payment->value],
            )
            ->groupBy('method')
            ->pluck('net_piasters', 'method')
            ->all();

        $byMethod = [];
        $collectedTotal = 0;
        foreach (PaymentMethod::cases() as $method) {
            $val = (int) ($paymentRows[$method->value] ?? 0);
            $byMethod[$method->value] = [
                'label' => $method->getLabel(),
                'amount_piasters' => $val,
            ];
            $collectedTotal += $val;
        }

        $apptTotals = Appointment::query()
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->whereBetween('appointment_date', [$fromDate, $toDate])
            ->selectRaw('COALESCE(SUM(total_piasters), 0) as invoiced, COALESCE(SUM(total_piasters - paid_piasters), 0) as uncollected')
            ->first();

        // 2. Expenses & Supplies
        $expenseRows = Expense::query()
            ->whereBetween('expense_date', [$fromDate, $toDate])
            ->selectRaw('category, COALESCE(SUM(amount_piasters), 0) as total_piasters')
            ->groupBy('category')
            ->pluck('total_piasters', 'category')
            ->all();

        $byCategory = [];
        $totalExpenses = 0;
        foreach (ExpenseCategory::cases() as $cat) {
            $val = (int) ($expenseRows[$cat->value] ?? 0);
            $byCategory[$cat->value] = [
                'label' => $cat->getLabel(),
                'amount_piasters' => $val,
            ];
            $totalExpenses += $val;
        }
        $suppliesPiasters = $byCategory[ExpenseCategory::Supplies->value]['amount_piasters'];
        $otherExpensesPiasters = $totalExpenses - $suppliesPiasters;

        // 3. Partners (Prosthetic Companies & External Labs)
        $partnerPeriodRows = DentalLabTransaction::query()
            ->join('dental_labs', 'dental_labs.id', '=', 'dental_lab_transactions.dental_lab_id')
            ->whereBetween('dental_lab_transactions.occurred_at', [$fromAt->copy()->utc(), $toAt->copy()->utc()])
            ->selectRaw(
                'dental_labs.id as lab_id, dental_labs.kind as partner_kind,
                COALESCE(SUM(CASE WHEN dental_lab_transactions.kind = ? THEN dental_lab_transactions.amount_piasters WHEN dental_lab_transactions.kind = ? THEN -dental_lab_transactions.amount_piasters ELSE 0 END), 0) as billed_piasters,
                COALESCE(SUM(CASE WHEN dental_lab_transactions.kind = ? THEN dental_lab_transactions.amount_piasters ELSE 0 END), 0) as paid_piasters',
                [
                    DentalLabTransactionKind::Charge->value,
                    DentalLabTransactionKind::Reversal->value,
                    DentalLabTransactionKind::Payment->value,
                ],
            )
            ->groupBy('dental_labs.id', 'dental_labs.kind')
            ->get()
            ->keyBy('lab_id');

        $prostheticBilled = 0;
        $prostheticPaid = 0;
        $externalLabBilled = 0;
        $externalLabPaid = 0;

        foreach ($partnerPeriodRows as $row) {
            if ($row->partner_kind === PartnerKind::ExternalLab->value) {
                $externalLabBilled += (int) $row->billed_piasters;
                $externalLabPaid += (int) $row->paid_piasters;
            } else {
                $prostheticBilled += (int) $row->billed_piasters;
                $prostheticPaid += (int) $row->paid_piasters;
            }
        }

        $partnersList = DentalLab::query()
            ->orderBy('kind')
            ->orderBy('name')
            ->get()
            ->map(function (DentalLab $lab) use ($partnerPeriodRows): array {
                $period = $partnerPeriodRows->get($lab->id);

                return [
                    'id' => $lab->id,
                    'name' => $lab->name,
                    'kind' => $lab->kind,
                    'period_billed_piasters' => (int) ($period->billed_piasters ?? 0),
                    'period_paid_piasters' => (int) ($period->paid_piasters ?? 0),
                    'total_billed_piasters' => $lab->total_billed_piasters,
                    'total_paid_piasters' => $lab->total_paid_piasters,
                    'balance_piasters' => $lab->balance_piasters,
                ];
            })
            ->all();

        // 4. Doctors' Shares
        $doctorRows = Appointment::query()
            ->join('doctors', 'doctors.id', '=', 'appointments.doctor_id')
            ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
            ->where('appointments.status', '!=', AppointmentStatus::Cancelled->value)
            ->whereBetween('appointments.appointment_date', [$fromDate, $toDate])
            ->selectRaw(
                'doctors.id as doctor_id, doctors.name as doctor_name, specialties.name as specialty_name,
                COUNT(appointments.id) as cases_count,
                COALESCE(SUM(appointments.consultation_doctor_share_piasters), 0) as consult_doc_piasters,
                COALESCE(SUM(appointments.doctor_share_piasters - appointments.consultation_doctor_share_piasters), 0) as procedure_doc_piasters,
                COALESCE(SUM(appointments.doctor_share_piasters), 0) as total_doc_piasters,
                COALESCE(SUM(appointments.center_share_piasters), 0) as total_center_piasters'
            )
            ->groupBy('doctors.id', 'doctors.name', 'specialties.name')
            ->orderByDesc('total_doc_piasters')
            ->get()
            ->map(fn ($row): array => [
                'doctor_id' => $row->doctor_id,
                'doctor_name' => $row->doctor_name,
                'specialty_name' => $row->specialty_name ?? '—',
                'cases_count' => (int) $row->cases_count,
                'consult_doc_piasters' => (int) $row->consult_doc_piasters,
                'procedure_doc_piasters' => (int) $row->procedure_doc_piasters,
                'total_doc_piasters' => (int) $row->total_doc_piasters,
                'total_center_piasters' => (int) $row->total_center_piasters,
            ])
            ->all();

        $totalDoctorShare = (int) collect($doctorRows)->sum('total_doc_piasters');
        $totalCenterShare = (int) collect($doctorRows)->sum('total_center_piasters');

        // 5. Salaries & Advances
        $salariesPaid = (int) EmployeePayroll::query()
            ->where('status', PayrollStatus::Paid->value)
            ->whereBetween('paid_at', [$fromAt->copy()->utc(), $toAt->copy()->utc()])
            ->sum('net_salary_piasters');

        $adjRows = EmployeeAdjustment::query()
            ->whereBetween('occurred_on', [$fromDate, $toDate])
            ->selectRaw('kind, COALESCE(SUM(amount_piasters), 0) as total_piasters')
            ->groupBy('kind')
            ->pluck('total_piasters', 'kind')
            ->all();

        $advancesPiasters = (int) ($adjRows[AdjustmentKind::Advance->value] ?? 0);
        $penaltiesPiasters = (int) ($adjRows[AdjustmentKind::Penalty->value] ?? 0);
        $bonusesPiasters = (int) ($adjRows[AdjustmentKind::Bonus->value] ?? 0);

        // 6. Net Summary
        $totalOutflows = $totalExpenses
            + $prostheticPaid
            + $externalLabPaid
            + $salariesPaid
            + $advancesPiasters
            + $totalDoctorShare;

        return [
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'income' => [
                'collected_total_piasters' => $collectedTotal,
                'invoiced_total_piasters' => (int) ($apptTotals->invoiced ?? 0),
                'uncollected_piasters' => (int) ($apptTotals->uncollected ?? 0),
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
            ],
            'net' => [
                'total_outflows_piasters' => $totalOutflows,
                'net_after_all_piasters' => $collectedTotal - $totalOutflows,
            ],
            'series' => $this->buildSeries($fromAt, $toAt),
        ];
    }

    /**
     * @return array<int, array{label: string, income_piasters: int, outflows_piasters: int}>
     */
    private function buildSeries(Carbon $fromAt, Carbon $toAt): array
    {
        $fromUtc = $fromAt->copy()->utc();
        $toUtc = $toAt->copy()->utc();

        $payments = Payment::query()
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->get(['kind', 'amount_piasters', 'paid_at']);

        $expenses = Expense::query()
            ->whereBetween('expense_date', [$fromAt->toDateString(), $toAt->toDateString()])
            ->get(['amount_piasters', 'expense_date']);

        $partnerPays = DentalLabTransaction::query()
            ->where('kind', DentalLabTransactionKind::Payment->value)
            ->whereBetween('occurred_at', [$fromUtc, $toUtc])
            ->get(['amount_piasters', 'occurred_at']);

        $salaryPays = EmployeePayroll::query()
            ->where('status', PayrollStatus::Paid->value)
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->get(['net_salary_piasters', 'paid_at']);

        // Single day -> 6 time buckets across the day so a smooth curve is always visible
        if ($fromAt->isSameDay($toAt)) {
            $buckets = [
                ['label' => '09 ص', 'start' => 0, 'end' => 11, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '12 م', 'start' => 12, 'end' => 14, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '03 م', 'start' => 15, 'end' => 17, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '06 م', 'start' => 18, 'end' => 20, 'income_piasters' => 0, 'outflows_piasters' => 0],
                ['label' => '09 م', 'start' => 21, 'end' => 23, 'income_piasters' => 0, 'outflows_piasters' => 0],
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
                $h = $pp->occurred_at->copy()->setTimezone('Africa/Cairo')->hour;
                $buckets[$findBucket($h)]['outflows_piasters'] += $pp->amount_piasters;
            }

            foreach ($salaryPays as $sp) {
                if ($sp->paid_at) {
                    $h = $sp->paid_at->copy()->setTimezone('Africa/Cairo')->hour;
                    $buckets[$findBucket($h)]['outflows_piasters'] += $sp->net_salary_piasters;
                }
            }

            // Expenses only have a date (no time), place in the first bucket for the day
            foreach ($expenses as $ex) {
                $buckets[0]['outflows_piasters'] += $ex->amount_piasters;
            }

            return array_map(fn ($b) => [
                'label' => $b['label'],
                'income_piasters' => max(0, $b['income_piasters']),
                'outflows_piasters' => max(0, $b['outflows_piasters']),
            ], $buckets);
        }

        // Multi-day range -> daily series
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
                $days[$key]['outflows_piasters'] += $ex->amount_piasters;
            }
        }

        foreach ($partnerPays as $pp) {
            $key = $pp->occurred_at->copy()->setTimezone('Africa/Cairo')->toDateString();
            if (isset($days[$key])) {
                $days[$key]['outflows_piasters'] += $pp->amount_piasters;
            }
        }

        foreach ($salaryPays as $sp) {
            if ($sp->paid_at) {
                $key = $sp->paid_at->copy()->setTimezone('Africa/Cairo')->toDateString();
                if (isset($days[$key])) {
                    $days[$key]['outflows_piasters'] += $sp->net_salary_piasters;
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
