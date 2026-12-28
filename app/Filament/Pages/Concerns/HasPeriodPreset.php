<?php

namespace App\Filament\Pages\Concerns;

use Carbon\Carbon;

trait HasPeriodPreset
{
    public string $preset = 'today';

    public string $fromDate = '';

    public string $toDate = '';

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
            'year' => [
                $this->fromDate = $now->copy()->startOfYear()->toDateString(),
                $this->toDate = $now->copy()->endOfYear()->toDateString(),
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
}
