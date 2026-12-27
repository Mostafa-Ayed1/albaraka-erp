<?php

namespace App\Filament\Pages;

use App\Enums\AppointmentStatus;
use App\Enums\PaymentKind;
use App\Models\AppointmentItem;
use App\Models\Doctor;
use App\Models\Payment;
use App\Models\Specialty;
use App\Models\User;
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

    public string $workstationId = '';

    public string $userId = '';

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
        $this->workstationId = '';
        $this->userId = '';
    }

    /**
     * @return Collection<int, User>
     */
    public function getUsersProperty(): Collection
    {
        return User::query()
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function updatedWorkstationId(): void
    {
        $this->specialtyId = '';
        $this->doctorId = '';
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
        return $this->baseItemsQuery()
            ->orderByDesc('id')
            ->limit(500)
            ->get();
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

    private function baseItemsQuery(): Builder
    {
        [$from, $to] = $this->resolvedDateRange();
        $workstation = $this->resolvedWorkstation();

        return AppointmentItem::query()
            ->with(['appointment.doctor.specialty'])
            ->whereHas('appointment', function (Builder $q) use ($from, $to, $workstation): void {
                $q->where('status', '!=', AppointmentStatus::Cancelled->value)
                    ->whereBetween('appointment_date', [$from, $to]);

                if ($workstation !== null) {
                    $workstation->scopeAppointments($q);
                }

                if ($this->userId !== '') {
                    $uid = (int) $this->userId;
                    $q->where(function (Builder $uq) use ($uid): void {
                        $uq->where('confirmed_by', $uid)
                            ->orWhereHas('payments', fn (Builder $pq) => $pq->where('received_by', $uid));
                    });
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
        $apptIds = $items->pluck('appointment.id')->filter()->unique()->values()->all();

        if ($this->userId !== '' && ! empty($apptIds)) {
            $collectedPiasters = (int) Payment::query()
                ->whereIn('appointment_id', $apptIds)
                ->where('received_by', (int) $this->userId)
                ->selectRaw('COALESCE(SUM(CASE WHEN kind = ? THEN amount_piasters ELSE -amount_piasters END), 0) as net', [PaymentKind::Payment->value])
                ->value('net');
        } else {
            $collectedPiasters = (int) $items->pluck('appointment')->unique('id')->sum('paid_piasters');
        }

        return [
            'count' => $items->count(),
            'total_piasters' => (int) $items->sum('line_total_piasters'),
            'collected_piasters' => $collectedPiasters,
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
