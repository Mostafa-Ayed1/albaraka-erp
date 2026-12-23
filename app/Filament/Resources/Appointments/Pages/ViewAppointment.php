<?php

namespace App\Filament\Resources\Appointments\Pages;

use App\Filament\Resources\Appointments\Actions\AppointmentActions;
use App\Filament\Resources\Appointments\AppointmentResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAppointment extends ViewRecord
{
    protected static string $resource = AppointmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            AppointmentActions::confirm(),
            AppointmentActions::recordPayment(),
            AppointmentActions::manageEmergency(),
            AppointmentActions::markVisited(),
            AppointmentActions::reschedule(),
            AppointmentActions::cancel(),
            AppointmentActions::whatsapp(),
            AppointmentActions::reminderWhatsapp(),
            AppointmentActions::printReceipt(),
        ];
    }
}
