<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNormalizer;
use App\Support\SlotFormatter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

class AppointmentNotifier
{
    public function whatsappText(Appointment $appointment): string
    {
        $appointment->loadMissing(['doctor', 'items']);

        $doctorOrService = $appointment->doctor
            ? "الطبيب: {$appointment->doctor->name}"
            : 'الخدمة: ' . ($appointment->items->pluck('item_name_snapshot')->implode('، ') ?: $appointment->type->getLabel());

        $dateAr = $appointment->appointment_date->locale('ar')->translatedFormat('l j F Y');
        $timeAr = SlotFormatter::toArabic12h($appointment->slot_time);

        $moneyLine = $appointment->remaining_piasters === 0
            ? 'تم سداد المبلغ بالكامل'
            : sprintf(
                'الإجمالي: %s · المدفوع: %s · المتبقي: %s',
                Money::format($appointment->total_piasters),
                Money::format($appointment->paid_piasters),
                Money::format($appointment->remaining_piasters),
            );

        $address = Setting::getValue('address') ?: 'مركز البركة الطبي — القاهرة والجيزة';

        $lines = [
            "أهلاً {$appointment->patient_name}،",
            'تم تأكيد حجزك في مركز البركة الطبي ✅',
            "كود الحجز: {$appointment->booking_code}",
            $doctorOrService,
            "الموعد: {$dateAr} الساعة {$timeAr}",
            $moneyLine,
            "العنوان: {$address}",
        ];

        return implode("\n", $lines);
    }

    public function whatsappUrl(Appointment $appointment): string
    {
        $waPhone = PhoneNormalizer::toWhatsApp($appointment->patient_phone);

        return 'https://wa.me/' . $waPhone . '?text=' . urlencode($this->whatsappText($appointment));
    }

    public function reminderWhatsappText(Appointment $appointment): string
    {
        $appointment->loadMissing(['doctor', 'items']);

        $doctorOrService = $appointment->doctor
            ? "الطبيب: {$appointment->doctor->name}"
            : 'الخدمة: ' . ($appointment->items->pluck('item_name_snapshot')->implode('، ') ?: $appointment->type->getLabel());

        $dateAr = $appointment->appointment_date->locale('ar')->translatedFormat('l j F Y');
        $timeAr = SlotFormatter::toArabic12h($appointment->slot_time);
        $queueLine = $appointment->queue_number ? "رقم الدور: {$appointment->queue_number}" : null;
        $remainingLine = $appointment->remaining_piasters > 0
            ? 'المتبقي عند الحضور: ' . Money::format($appointment->remaining_piasters)
            : 'تم سداد المبلغ بالكامل';
        $address = Setting::getValue('address') ?: 'مركز البركة الطبي — القاهرة والجيزة';

        return implode("\n", array_filter([
            "تذكير بموعدك في مركز البركة الطبي 🏥",
            "أهلاً {$appointment->patient_name}، نذكرك بموعد حجزك ({$appointment->booking_code}):",
            $doctorOrService,
            "الموعد: {$dateAr} الساعة {$timeAr}",
            $queueLine,
            $remainingLine,
            "العنوان: {$address}",
        ]));
    }

    public function reminderWhatsappUrl(Appointment $appointment): string
    {
        $waPhone = PhoneNormalizer::toWhatsApp($appointment->patient_phone);

        return 'https://wa.me/' . $waPhone . '?text=' . rawurlencode($this->reminderWhatsappText($appointment));
    }

    public function notifyStaffOfNewWebsiteBooking(Appointment $appointment): void
    {
        try {
            $recipients = User::permission('appointments.view')
                ->get()
                ->filter(fn (User $staff): bool => $staff->canAccessAppointment($appointment));

            if ($recipients->isEmpty()) {
                return;
            }

            Notification::make()
                ->title("حجز جديد من الموقع ({$appointment->booking_code})")
                ->body("{$appointment->patient_name} — {$appointment->patient_phone}")
                ->info()
                ->actions([
                    Action::make('view')
                        ->label('عرض الحجز')
                        ->url("/admin/appointments/{$appointment->id}"),
                ])
                ->sendToDatabase($recipients);
        } catch (\Throwable) {
            // Do not fail a patient booking if notification dispatch encounters an issue.
        }
    }
}
