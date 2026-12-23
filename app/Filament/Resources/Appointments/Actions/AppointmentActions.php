<?php

namespace App\Filament\Resources\Appointments\Actions;

use Filament\Actions\Action;

class AppointmentActions
{
    public static function confirm(): Action
    {
        return LifecycleActions::confirm();
    }

    public static function recordPayment(): Action
    {
        return LifecycleActions::recordPayment();
    }

    public static function markVisited(): Action
    {
        return LifecycleActions::markVisited();
    }

    public static function reschedule(): Action
    {
        return LifecycleActions::reschedule();
    }

    public static function cancel(): Action
    {
        return LifecycleActions::cancel();
    }

    public static function whatsapp(): Action
    {
        return CommunicationActions::whatsapp();
    }

    public static function reminderWhatsapp(): Action
    {
        return CommunicationActions::reminderWhatsapp();
    }

    public static function printReceipt(): Action
    {
        return CommunicationActions::printReceipt();
    }

    public static function dentalSettlement(): Action
    {
        return SettlementActions::dentalSettlement();
    }

    public static function labSettlement(): Action
    {
        return SettlementActions::labSettlement();
    }

    public static function manageEmergency(): Action
    {
        return SettlementActions::manageEmergency();
    }
}
