<?php

namespace App\Filament\Pages;

use App\Enums\AppointmentStatus;
use App\Enums\WorkShift;
use App\Models\AppointmentItem;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Models\Workstation;
use App\Support\Money;
use App\Support\SlotFormatter;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class ClinicRevenueReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'إيرادات العيادات';

    protected static ?string $title = 'تقرير إيرادات العيادات';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.clinic-revenue-report';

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
     * @return Collection<int, AppointmentItem>
     */
    public function getItemsProperty(): Collection
    {
        return $this->baseItemsQuery(WorkShift::tryFromNullable($this->shift))
            ->orderByDesc('id')
            ->limit(500)
            ->get();
    }

    /**
     * @return array{
     *     is_single_day: bool,
     *     items: array<string, array{key: string, label: string, time_range: string, count: int, total_piasters: int, collected_piasters: int}>,
     *     total: array{count: int, total_piasters: int, collected_piasters: int}
     * }
     */
    public function getShiftBreakdownProperty(): array
    {
        [$from, $to] = $this->resolvedDateRange();
        $rows = $this->baseItemsQuery(null)->get();

        $buckets = [];
        foreach (WorkShift::cases() as $s) {
            $buckets[$s->value] = [
                'key' => $s->value,
                'label' => $s->shortLabel(),
                'time_range' => $s->timeRangeLabel(),
                'count' => 0,
                'total_piasters' => 0,
                'collected_piasters' => 0,
                '_appt_ids' => [],
            ];
        }

        foreach ($rows as $item) {
            $appt = $item->appointment;
            $sKey = WorkShift::fromSlotTime($appt?->slot_time)->value;
            $buckets[$sKey]['count']++;
            $buckets[$sKey]['total_piasters'] += (int) $item->line_total_piasters;
            if ($appt !== null && ! isset($buckets[$sKey]['_appt_ids'][$appt->id])) {
                $buckets[$sKey]['_appt_ids'][$appt->id] = true;
                $buckets[$sKey]['collected_piasters'] += (int) $appt->paid_piasters;
            }
        }

        $total = ['count' => 0, 'total_piasters' => 0, 'collected_piasters' => 0];
        foreach ($buckets as &$b) {
            unset($b['_appt_ids']);
            $total['count'] += $b['count'];
            $total['total_piasters'] += $b['total_piasters'];
            $total['collected_piasters'] += $b['collected_piasters'];
        }
        unset($b);

        return [
            'is_single_day' => $from === $to,
            'items' => $buckets,
            'total' => $total,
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

    private function baseItemsQuery(?WorkShift $shiftFilter): Builder
    {
        [$from, $to] = $this->resolvedDateRange();
        $workstation = $this->resolvedWorkstation();

        return AppointmentItem::query()
            ->with(['appointment.doctor.specialty'])
            ->whereHas('appointment', function (Builder $q) use ($from, $to, $shiftFilter, $workstation): void {
                $q->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->whereBetween('appointment_date', [$from, $to]);

                if ($workstation !== null) {
                    $workstation->scopeAppointments($q);
                }

                if ($shiftFilter !== null) {
                    $q->whereBetween('slot_time', $shiftFilter->slotTimeBounds());
                }

                if ($this->doctorId !== '') {
                    $q->where('doctor_id', (int) $this->doctorId);
                }

                if ($this->specialtyId !== '') {
                    $q->whereHas('doctor', fn (Builder $dq) => $dq->where('specialty_id', (int) $this->specialtyId));
                }
            })
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%' . trim($this->search) . '%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->where('item_name_snapshot', 'like', $term)
                        ->orWhereHas('appointment', function (Builder $aq) use ($term): void {
                            $aq->where('patient_name', 'like', $term)
                                ->orWhere('booking_code', 'like', $term)
                                ->orWhere('patient_phone', 'like', $term);
                        });
                });
            });
    }

    public function getTotalsProperty(): array
    {
        $items = $this->items;

        return [
            'count' => $items->count(),
            'total_piasters' => (int) $items->sum('line_total_piasters'),
            'collected_piasters' => (int) $items->pluck('appointment')->unique('id')->sum('paid_piasters'),
        ];
    }

    public function exportExcel(): StreamedResponse
    {
        $items = $this->items;
        $filename = 'clinic-revenue-' . ($this->fromDate ?: now()->toDateString()) . '-to-' . ($this->toDate ?: now()->toDateString()) . '.csv';

        return response()->streamDownload(function () use ($items): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM for Arabic Excel compatibility
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'التاريخ / الوقت',
                'الشيفت',
                'العيادة',
                'الطبيب',
                'التخصص',
                'كود الحجز',
                'المريض',
                'حالة السداد',
                'النوع',
                'الخدمة',
                'الكمية',
                'السعر (ج.م)',
            ]);

            foreach ($items as $item) {
                $appt = $item->appointment;
                $dateStr = $appt?->appointment_date?->format('Y-m-d') ?? '—';
                $timeStr = $appt?->slot_time ? SlotFormatter::toArabic12h($appt->slot_time) : '';

                fputcsv($out, [
                    trim($dateStr . ' ' . $timeStr),
                    $appt?->slot_time ? WorkShift::fromSlotTime($appt->slot_time)->shortLabel() : '—',
                    $appt?->type?->getLabel() ?? '—',
                    $appt?->doctor?->name ?? '—',
                    $appt?->doctor?->specialty?->name ?? '—',
                    $appt?->booking_code ?? '—',
                    $appt?->patient_name ?? '—',
                    $appt?->payment_status?->getLabel() ?? '—',
                    $item->item_type?->getLabel() ?? '—',
                    $item->item_name_snapshot,
                    $item->quantity,
                    number_format(Money::toEgp($item->line_total_piasters), 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
