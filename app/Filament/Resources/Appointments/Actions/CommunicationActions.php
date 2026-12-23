<?php

namespace App\Filament\Resources\Appointments\Actions;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Services\BookingService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

class CommunicationActions
{
    public static function whatsapp(): Action
    {
        return Action::make('whatsapp')
            ->label('واتساب')
            ->color('gray')
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->url(fn (Appointment $record): string => app(BookingService::class)->whatsappUrl($record), shouldOpenInNewTab: true);
    }

    public static function reminderWhatsapp(): Action
    {
        return Action::make('reminder_whatsapp')
            ->label('تذكير المريض')
            ->color('info')
            ->icon('heroicon-o-bell-alert')
            ->visible(fn (Appointment $record): bool => $record->status === AppointmentStatus::Confirmed)
            ->url(fn (Appointment $record): string => app(BookingService::class)->reminderWhatsappUrl($record), shouldOpenInNewTab: true);
    }

    public static function printReceipt(): Action
    {
        return Action::make('print_receipt')
            ->label('طباعة ريسيت')
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->action(function (Appointment $record, Component $livewire): void {
                $livewire->dispatch(
                    'brk-print-receipt',
                    url: route('appointments.receipt', $record) . '?embed=1&_t=' . time(),
                );
            });
    }
}
