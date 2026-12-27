<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Models\Workstation;
use App\Services\FinancialReportService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use UnitEnum;

class FinancialReportPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static string|UnitEnum|null $navigationGroup = 'المالية والتقارير';

    protected static ?string $navigationLabel = 'التقارير المالية';

    protected static ?string $title = 'التقارير المالية الشاملة';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.financial-report';

    public string $preset = 'today';

    public string $fromDate = '';

    public string $toDate = '';

    public string $workstationId = 'all';

    public string $userId = 'all';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    public function mount(): void
    {
        $this->applyPreset('today');
    }

    public function applyPreset(string $preset): void
    {
        $this->preset = $preset;
        $now = Carbon::now('Africa/Cairo');

        match ($preset) {
            'today' => [
                $this->fromDate = $now->toDateString(),
                $this->toDate = $now->toDateString(),
            ],
            'week' => [
                $this->fromDate = $now->copy()->startOfWeek(Carbon::SATURDAY)->toDateString(),
                $this->toDate = $now->copy()->endOfWeek(Carbon::FRIDAY)->toDateString(),
            ],
            'last_month' => [
                $this->fromDate = $now->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                $this->toDate = $now->copy()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            default => [
                $this->fromDate = $now->copy()->startOfMonth()->toDateString(),
                $this->toDate = $now->copy()->endOfMonth()->toDateString(),
            ],
        };
    }

    public function updatedFromDate(): void
    {
        $this->preset = 'custom';
    }

    public function updatedToDate(): void
    {
        $this->preset = 'custom';
    }

    public function applyWorkstation(string $workstationId): void
    {
        $this->workstationId = $workstationId;
    }

    public function applyUser(string $userId): void
    {
        $this->userId = $userId;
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

    public function getReportProperty(): array
    {
        $today = Carbon::now('Africa/Cairo')->toDateString();
        $from = $this->fromDate !== '' ? $this->fromDate : $today;
        $to = $this->toDate !== '' ? $this->toDate : $today;

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $workstation = ($this->workstationId !== '' && $this->workstationId !== 'all')
            ? Workstation::with(['specialties', 'users'])->find((int) $this->workstationId)
            : null;

        $staffUser = ($this->userId !== '' && $this->userId !== 'all')
            ? User::query()->find((int) $this->userId)
            : null;

        return app(FinancialReportService::class)->summarize(
            $from,
            $to,
            $workstation,
            $staffUser,
        );
    }
}
