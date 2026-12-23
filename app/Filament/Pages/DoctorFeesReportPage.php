<?php

namespace App\Filament\Pages;

use App\Enums\AppointmentStatus;
use App\Enums\WorkShift;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Specialty;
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

    public static function canAccess(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    public function mount(): void
    {
        $now = Carbon::now('Africa/Cairo');
        $this->fromDate = $now->copy()->startOfMonth()->toDateString();
        $this->toDate = $now->copy()->endOfMonth()->toDateString();
    }

    public function resetFilters(): void
    {
        $now = Carbon::now('Africa/Cairo');
        $this->fromDate = $now->copy()->startOfMonth()->toDateString();
        $this->toDate = $now->copy()->endOfMonth()->toDateString();
        $this->search = '';
        $this->specialtyId = '';
        $this->doctorId = '';
        $this->shift = '';
    }

    public function selectShift(string $shift): void
    {
        $this->shift = $shift;
    }

    public function getSpecialtiesProperty(): Collection
    {
        return Specialty::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id');
    }

    public function getDoctorsProperty(): Collection
    {
        return Doctor::query()
            ->when($this->specialtyId !== '', fn (Builder $q) => $q->where('specialty_id', (int) $this->specialtyId))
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
        $from = $this->fromDate !== '' ? $this->fromDate : Carbon::now('Africa/Cairo')->startOfMonth()->toDateString();
        $to = $this->toDate !== '' ? $this->toDate : Carbon::now('Africa/Cairo')->endOfMonth()->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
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

        return Appointment::query()
            ->join('doctors', 'doctors.id', '=', 'appointments.doctor_id')
            ->leftJoin('specialties', 'specialties.id', '=', 'doctors.specialty_id')
            ->where('appointments.status', '!=', AppointmentStatus::Cancelled->value)
            ->whereBetween('appointments.appointment_date', [$from, $to])
            ->when($shiftFilter !== null, fn (Builder $q) => $q->whereBetween('appointments.slot_time', $shiftFilter->slotTimeBounds()))
            ->when($this->specialtyId !== '', fn (Builder $q) => $q->where('doctors.specialty_id', (int) $this->specialtyId))
            ->when($this->doctorId !== '', fn (Builder $q) => $q->where('doctors.id', (int) $this->doctorId))
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%' . trim($this->search) . '%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('doctors.name', 'like', $term)
                        ->orWhere('specialties.name', 'like', $term);
                });
            })
            ->selectRaw(
                'doctors.id as doctor_id,
                doctors.name as doctor_name,
                doctors.commission_percent as doc_commission_percent,
                specialties.name as specialty_name,
                specialties.default_commission_percent as specialty_commission_percent,
                COALESCE(SUM(appointments.total_piasters), 0) as gross_piasters,
                COALESCE(SUM(appointments.prosthetic_cost_piasters + appointments.supplies_cost_piasters), 0) as lab_deduction_piasters,
                COALESCE(SUM(appointments.doctor_share_piasters), 0) as due_piasters'
            )
            ->groupBy(
                'doctors.id',
                'doctors.name',
                'doctors.commission_percent',
                'specialties.name',
                'specialties.default_commission_percent'
            )
            ->orderByDesc('due_piasters')
            ->get()
            ->map(function ($row): array {
                $gross = (int) $row->gross_piasters;
                $deduction = (int) $row->lab_deduction_piasters;
                $net = max(0, $gross - $deduction);
                $due = (int) $row->due_piasters;
                $configuredPct = $row->doc_commission_percent ?? $row->specialty_commission_percent;
                $pct = $configuredPct !== null
                    ? number_format((float) $configuredPct, 2) . '%'
                    : ($net > 0 ? number_format(($due / $net) * 100, 2) . '%' : '0.00%');

                return [
                    'doctor_id' => (int) $row->doctor_id,
                    'doctor_name' => $row->doctor_name,
                    'specialty_name' => $row->specialty_name ?? '—',
                    'gross_piasters' => $gross,
                    'lab_deduction_piasters' => $deduction,
                    'net_piasters' => $net,
                    'effective_percent' => $pct,
                    'due_piasters' => $due,
                ];
            })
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
