<?php

namespace App\Filament\Pages;

use App\Enums\AppointmentStatus;
use App\Enums\DentalLabTransactionKind;
use App\Enums\PartnerKind;
use App\Enums\PaymentKind;
use App\Enums\WorkShift;
use App\Models\Appointment;
use App\Models\DentalLabTransaction;
use App\Models\Doctor;
use App\Models\Payment;
use App\Models\Specialty;
use App\Models\Workstation;
use App\Services\CommissionCalculator;
use App\Support\Money;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class DoctorFeesReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'أتعاب الأطباء';

    protected static ?string $title = 'أتعاب الأطباء';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.doctor-fees-report';

    public string $fromDate = '';

    public string $toDate = '';

    public string $search = '';

    public string $specialtyId = '';

    public string $doctorId = '';

    public string $shift = '';

    public string $workstationId = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    public function mount(): void
    {
        $today = Carbon::now('Africa/Cairo')->toDateString();
        $this->fromDate = $today;
        $this->toDate = $today;
    }

    public function resetFilters(): void
    {
        $today = Carbon::now('Africa/Cairo')->toDateString();
        $this->fromDate = $today;
        $this->toDate = $today;
        $this->search = '';
        $this->specialtyId = '';
        $this->doctorId = '';
        $this->shift = '';
        $this->workstationId = '';
    }

    public function updatedWorkstationId(): void
    {
        $this->specialtyId = '';
        $this->doctorId = '';
    }

    public function selectShift(string $shift): void
    {
        $this->shift = $shift;
    }

    /**
     * @return Collection<int, Workstation>
     */
    public function getWorkstationsProperty(): Collection
    {
        return Workstation::query()
            ->orderByDesc('is_active')
            ->orderBy('floor')
            ->orderBy('name')
            ->get();
    }

    public function getSpecialtiesProperty(): Collection
    {
        $ws = $this->resolvedWorkstation();
        if ($ws !== null) {
            return $ws->specialties()->orderBy('sort_order')->orderBy('name')->pluck('specialties.name', 'specialties.id');
        }

        return Specialty::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id');
    }

    public function getDoctorsProperty(): Collection
    {
        $ws = $this->resolvedWorkstation();

        return Doctor::query()
            ->when($this->specialtyId !== '', fn (Builder $q) => $q->where('specialty_id', (int) $this->specialtyId))
            ->when($this->specialtyId === '' && $ws !== null, function (Builder $q) use ($ws): void {
                $ids = $ws->specialties->pluck('id')->all();
                if (! empty($ids)) {
                    $q->whereIn('specialty_id', $ids);
                }
            })
            ->orderBy('name')
            ->pluck('name', 'id');
    }

    /**
     * @return array<int, array{
     *     doctor_id: int,
     *     doctor_name: string,
     *     specialty_name: string,
     *     gross_piasters: int,
     *     lab_deduction_piasters: int,
     *     net_piasters: int,
     *     effective_percent: string,
     *     due_piasters: int,
     * }>
     */
    public function getRowsProperty(): array
    {
        return $this->queryRows(WorkShift::tryFromNullable($this->shift));
    }

    /**
     * @return array{
     *     is_single_day: bool,
     *     items: array<string, array{key: string, label: string, time_range: string, due_piasters: int, net_piasters: int}>,
     *     total: array{due_piasters: int, net_piasters: int}
     * }
     */
    public function getShiftTotalsProperty(): array
    {
        [$from, $to] = $this->resolvedDateRange();
        $items = [];
        $totalDue = 0;
        $totalNet = 0;

        foreach (WorkShift::cases() as $s) {
            $rows = $this->queryRows($s);
            $due = (int) collect($rows)->sum('due_piasters');
            $net = (int) collect($rows)->sum('net_piasters');
            $items[$s->value] = [
                'key' => $s->value,
                'label' => $s->shortLabel(),
                'time_range' => $s->timeRangeLabel(),
                'due_piasters' => $due,
                'net_piasters' => $net,
            ];
            $totalDue += $due;
            $totalNet += $net;
        }

        return [
            'is_single_day' => $from === $to,
            'items' => $items,
            'total' => [
                'due_piasters' => $totalDue,
                'net_piasters' => $totalNet,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolvedDateRange(): array
    {
        $today = Carbon::now('Africa/Cairo')->toDateString();
        $from = $this->fromDate !== '' ? $this->fromDate : $today;
        $to = $this->toDate !== '' ? $this->toDate : $today;

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }

    private function resolvedWorkstation(): ?Workstation
    {
        if ($this->workstationId === '' || $this->workstationId === 'all') {
            return null;
        }

        return Workstation::with('specialties')->find((int) $this->workstationId);
    }

    /**
     * @return array<int, array{
     *     doctor_id: int,
     *     doctor_name: string,
     *     specialty_name: string,
     *     gross_piasters: int,
     *     lab_deduction_piasters: int,
     *     net_piasters: int,
     *     effective_percent: string,
     *     due_piasters: int,
     * }>
     */
    private function queryRows(?WorkShift $shiftFilter): array
    {
        [$from, $to] = $this->resolvedDateRange();
        $workstation = $this->resolvedWorkstation();

        $fromUtc = Carbon::parse($from, 'Africa/Cairo')->startOfDay()->utc();
        $toUtc = Carbon::parse($to, 'Africa/Cairo')->endOfDay()->utc();
        $wsSpecialtyIds = $workstation
            ? $workstation->specialties()->pluck('specialties.id')->map(fn ($id): int => (int) $id)->all()
            : [];

        $periodPayments = Payment::query()
            ->whereBetween('paid_at', [$fromUtc, $toUtc])
            ->whereHas('appointment', function (Builder $aq) use ($workstation): void {
                $aq->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->whereNotNull('doctor_id');

                if ($workstation !== null) {
                    $workstation->scopeAppointments($aq);
                }

                if ($this->doctorId !== '') {
                    $aq->where('doctor_id', (int) $this->doctorId);
                }

                if ($this->specialtyId !== '') {
                    $aq->whereHas('doctor', fn (Builder $dq) => $dq->where('specialty_id', (int) $this->specialtyId));
                }

                if (trim($this->search) !== '') {
                    $term = '%' . trim($this->search) . '%';
                    $aq->whereHas('doctor', function (Builder $dq) use ($term): void {
                        $dq->where('name', 'like', $term)
                            ->orWhereHas('specialty', fn (Builder $sq) => $sq->where('name', 'like', $term));
                    });
                }
            })
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get(['appointment_id', 'kind', 'amount_piasters', 'paid_at']);

        $paidApptIds = $periodPayments->pluck('appointment_id')->unique()->filter()->values()->all();

        $priorPaidByAppt = ! empty($paidApptIds)
            ? Payment::query()
                ->whereIn('appointment_id', $paidApptIds)
                ->where('paid_at', '<', $fromUtc)
                ->selectRaw('appointment_id, GREATEST(0, COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0)) as prior_paid', [PaymentKind::Payment->value])
                ->groupBy('appointment_id')
                ->pluck('prior_paid', 'appointment_id')
                ->map(fn ($v): int => (int) $v)
                ->all()
            : [];

        $appointmentsById = ! empty($paidApptIds)
            ? Appointment::query()
                ->join('doctors', 'doctors.id', '=', 'appointments.doctor_id')
                ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
                ->whereIn('appointments.id', $paidApptIds)
                ->where('appointments.status', '!=', AppointmentStatus::Cancelled->value)
                ->get([
                    'appointments.id',
                    'appointments.total_piasters',
                    'appointments.consultation_doctor_share_piasters',
                    'appointments.doctor_share_piasters',
                    'appointments.center_share_piasters',
                    'appointments.prosthetic_cost_piasters',
                    'appointments.supplies_cost_piasters',
                    'appointments.nurse_fee_piasters',
                    'doctors.id as doctor_id',
                    'doctors.name as doctor_name',
                    'doctors.commission_percent as doc_commission_percent',
                    'specialties.name as specialty_name',
                    'specialties.default_commission_percent as specialty_commission_percent',
                    'specialties.fixed_doctor_fee_piasters as specialty_fixed_fee_piasters',
                ])
                ->keyBy('id')
                ->all()
            : [];

        $paymentEvents = app(CommissionCalculator::class)->computePaymentEarnedEvents(
            $periodPayments,
            $priorPaidByAppt,
            $appointmentsById,
        );

        if ($shiftFilter !== null) {
            $paymentEvents = array_values(array_filter(
                $paymentEvents,
                fn (array $ev): bool => $ev['shift'] === $shiftFilter,
            ));
        }

        $partnerPayments = DentalLabTransaction::query()
            ->join('dental_labs', 'dental_labs.id', '=', 'dental_lab_transactions.dental_lab_id')
            ->join('doctors', 'doctors.id', '=', 'dental_lab_transactions.doctor_id')
            ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
            ->where('dental_lab_transactions.kind', DentalLabTransactionKind::Payment->value)
            ->whereIn('dental_labs.kind', [PartnerKind::ExternalLab->value, PartnerKind::Prosthetic->value])
            ->whereNotNull('dental_lab_transactions.doctor_id')
            ->whereBetween('dental_lab_transactions.occurred_at', [$fromUtc, $toUtc])
            ->when($workstation !== null, function (Builder $q) use ($workstation, $wsSpecialtyIds): void {
                $q->where(function (Builder $sub) use ($workstation, $wsSpecialtyIds): void {
                    if (! empty($wsSpecialtyIds)) {
                        $sub->whereIn('doctors.specialty_id', $wsSpecialtyIds);
                    }
                    if ($workstation->allow_lab) {
                        $sub->orWhere(function (Builder $labDoc): void {
                            $labDoc->whereIn('specialties.slug', ['maaml', 'ashaa', 'lab', 'radiology'])
                                ->orWhere('specialties.name', 'like', '%معمل%')
                                ->orWhere('specialties.name', 'like', '%أشعة%')
                                ->orWhere('specialties.name', 'like', '%اشعة%');
                        });
                    }
                    if (empty($wsSpecialtyIds) && ! $workstation->allow_lab) {
                        $sub->whereRaw('1 = 0');
                    }
                });
            })
            ->when($this->specialtyId !== '', fn (Builder $q) => $q->where('doctors.specialty_id', (int) $this->specialtyId))
            ->when($this->doctorId !== '', fn (Builder $q) => $q->where('doctors.id', (int) $this->doctorId))
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%' . trim($this->search) . '%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('doctors.name', 'like', $term)
                        ->orWhere('specialties.name', 'like', $term);
                });
            })
            ->get([
                'doctors.id as doctor_id',
                'doctors.name as doctor_name',
                'doctors.commission_percent as doc_commission_percent',
                'specialties.name as specialty_name',
                'specialties.default_commission_percent as specialty_commission_percent',
                'specialties.fixed_doctor_fee_piasters as specialty_fixed_fee_piasters',
                'dental_labs.kind as partner_kind',
                'dental_lab_transactions.amount_piasters',
                'dental_lab_transactions.occurred_at',
            ]);

        if ($shiftFilter !== null) {
            $partnerPayments = $partnerPayments->filter(
                fn ($tx): bool => WorkShift::fromCarbon(Carbon::parse($tx->occurred_at)) === $shiftFilter,
            );
        }

        $buckets = [];
        foreach ($paymentEvents as $ev) {
            $row = $ev['appointment'];
            $docId = (int) $row->doctor_id;
            $buckets[$docId] ??= [
                'doctor_id' => $docId,
                'doctor_name' => $row->doctor_name,
                'specialty_name' => $row->specialty_name ?? '—',
                'doc_commission_percent' => $row->doc_commission_percent,
                'specialty_commission_percent' => $row->specialty_commission_percent,
                'specialty_fixed_fee_piasters' => $row->specialty_fixed_fee_piasters,
                'gross_piasters' => 0,
                'lab_deduction_piasters' => 0,
                'due_piasters' => 0,
            ];

            $buckets[$docId]['gross_piasters'] += $ev['paid_delta'];
            $buckets[$docId]['lab_deduction_piasters'] += $ev['direct_cost_delta'];
            $buckets[$docId]['due_piasters'] += $ev['doctor_delta'];
        }

        // Remove zeroed-out doctor rows (e.g., paid and fully refunded in same period) unless they also have partner deductions
        $buckets = array_filter($buckets, fn (array $b): bool => $b['gross_piasters'] !== 0 || $b['lab_deduction_piasters'] !== 0 || $b['due_piasters'] !== 0);

        foreach ($partnerPayments as $tx) {
            $docId = (int) $tx->doctor_id;
            if (! isset($buckets[$docId])) {
                $buckets[$docId] = [
                    'doctor_id' => $docId,
                    'doctor_name' => $tx->doctor_name,
                    'specialty_name' => $tx->specialty_name ?? '—',
                    'doc_commission_percent' => $tx->doc_commission_percent,
                    'specialty_commission_percent' => $tx->specialty_commission_percent,
                    'specialty_fixed_fee_piasters' => $tx->specialty_fixed_fee_piasters,
                    'gross_piasters' => 0,
                    'lab_deduction_piasters' => 0,
                    'due_piasters' => 0,
                ];
            }

            $amount = (int) $tx->amount_piasters;
            $pKind = $tx->partner_kind instanceof PartnerKind
                ? $tx->partner_kind
                : PartnerKind::from((string) $tx->partner_kind);
            $doctorDeduction = $pKind->doctorDeductionPiasters($amount);

            $buckets[$docId]['lab_deduction_piasters'] += $amount;
            $buckets[$docId]['due_piasters'] -= $doctorDeduction;
        }

        return collect($buckets)
            ->map(function (array $row): array {
                $gross = (int) $row['gross_piasters'];
                $deduction = (int) $row['lab_deduction_piasters'];
                $net = max(0, $gross - $deduction);
                $due = (int) $row['due_piasters'];
                $fixedFee = $row['specialty_fixed_fee_piasters'] !== null ? (int) $row['specialty_fixed_fee_piasters'] : null;
                $configuredPct = $row['specialty_commission_percent'] ?? $row['doc_commission_percent'];

                if ($fixedFee !== null && $fixedFee > 0) {
                    $pct = 'ثابت ' . Money::format($fixedFee) . ' / حالة';
                } else {
                    $pct = $configuredPct !== null
                        ? number_format((float) $configuredPct, 2) . '%'
                        : ($net > 0 ? number_format(($due / $net) * 100, 2) . '%' : '0.00%');
                }

                return [
                    'doctor_id' => $row['doctor_id'],
                    'doctor_name' => $row['doctor_name'],
                    'specialty_name' => $row['specialty_name'],
                    'gross_piasters' => $gross,
                    'lab_deduction_piasters' => $deduction,
                    'net_piasters' => $net,
                    'effective_percent' => $pct,
                    'due_piasters' => $due,
                ];
            })
            ->sortByDesc('due_piasters')
            ->values()
            ->all();
    }

    public function getTotalDuePiastersProperty(): int
    {
        return (int) collect($this->rows)->sum('due_piasters');
    }

    public function exportExcel(): StreamedResponse
    {
        $rows = $this->rows;
        $filename = 'doctor-fees-' . ($this->fromDate ?: now()->toDateString()) . '-to-' . ($this->toDate ?: now()->toDateString()) . '.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'الدكتور',
                'التخصص',
                'إجمالي الإيراد (ج.م)',
                'خصومات المعامل والمستلزمات (ج.م)',
                'الصافي (ج.م)',
                'النسبة',
                'المستحق (ج.م)',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['doctor_name'],
                    $row['specialty_name'],
                    number_format(Money::toEgp($row['gross_piasters']), 2, '.', ''),
                    number_format(Money::toEgp($row['lab_deduction_piasters']), 2, '.', ''),
                    number_format(Money::toEgp($row['net_piasters']), 2, '.', ''),
                    $row['effective_percent'],
                    number_format(Money::toEgp($row['due_piasters']), 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
