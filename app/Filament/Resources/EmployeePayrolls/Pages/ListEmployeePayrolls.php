<?php

namespace App\Filament\Resources\EmployeePayrolls\Pages;

use App\Filament\Resources\EmployeePayrolls\EmployeePayrollResource;
use App\Services\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListEmployeePayrolls extends ListRecords
{
    protected static string $resource = EmployeePayrollResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate_month')
                ->label('تجهيز رواتب الشهر')
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->visible(fn (): bool => auth()->user()?->can('payroll.manage') ?? false)
                ->modalHeading('تجهيز كشف رواتب الشهر')
                ->modalSubmitActionLabel('تجهيز')
                ->modalCancelActionLabel('رجوع')
                ->schema([
                    TextInput::make('month')
                        ->label('الشهر (YYYY-MM)')
                        ->default(now('Africa/Cairo')->format('Y-m'))
                        ->regex('/^\d{4}-(0[1-9]|1[0-2])$/')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $count = app(PayrollService::class)->generateForMonth($data['month']);

                    Notification::make()
                        ->title("تم تجهيز {$count} سجل راتب لشهر {$data['month']}")
                        ->success()
                        ->send();
                }),
        ];
    }
}
