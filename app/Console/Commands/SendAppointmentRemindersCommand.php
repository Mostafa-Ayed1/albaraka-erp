<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Models\Appointment;
use App\Models\User;
use App\Services\AppointmentNotifier;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Spatie\Activitylog\Models\Activity;

class SendAppointmentRemindersCommand extends Command
{
    protected $signature = 'appointments:send-reminders';

    protected $description = 'إرسال إشعارات تذكير لموظفي الاستقبال بمواعيد الغد المؤكدة';

    public function handle(AppointmentNotifier $notifier): int
    {
        $tomorrow = Carbon::tomorrow('Africa/Cairo')->toDateString();

        $appointments = Appointment::query()
            ->with(['doctor', 'items'])
            ->where('status', AppointmentStatus::Confirmed->value)
            ->whereDate('appointment_date', $tomorrow)
            ->orderBy('slot_time')
            ->get();

        $sentCount = 0;
        $staff = User::permission('appointments.view')->get();

        foreach ($appointments as $appointment) {
            $alreadySent = Activity::query()
                ->where('subject_type', Appointment::class)
                ->where('subject_id', $appointment->id)
                ->where('description', 'appointment_reminder_dispatched')
                ->whereDate('created_at', Carbon::today('Africa/Cairo')->toDateString())
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $recipients = $staff->filter(fn (User $u): bool => $u->canAccessAppointment($appointment));
            if ($recipients->isNotEmpty()) {
                Notification::make()
                    ->title("تذكير موعد الغد: {$appointment->patient_name} ({$appointment->booking_code})")
                    ->body($appointment->doctor?->name ? "الطبيب: {$appointment->doctor->name}" : $appointment->type->getLabel())
                    ->info()
                    ->actions([
                        Action::make('whatsapp_reminder')
                            ->label('إرسال تذكير واتساب')
                            ->url($notifier->reminderWhatsappUrl($appointment))
                            ->openUrlInNewTab(),
                        Action::make('view_appt')
                            ->label('عرض الحجز')
                            ->url(AppointmentResource::getUrl('view', ['record' => $appointment])),
                    ])
                    ->sendToDatabase($recipients);
            }

            activity()
                ->performedOn($appointment)
                ->withProperties(['appointment_date' => $tomorrow])
                ->log('appointment_reminder_dispatched');

            $sentCount++;
        }

        $this->info("Dispatched {$sentCount} appointment reminder(s) for {$tomorrow}.");

        return self::SUCCESS;
    }
}
