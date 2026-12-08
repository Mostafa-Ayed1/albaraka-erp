<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Console\Command;

class ExpirePendingAppointmentsCommand extends Command
{
    protected $signature = 'appointments:expire-pending';

    protected $description = 'إلغاء الحجوزات المعلقة غير المدفوعة بعد انتهاء مهلة الانتظار';

    public function handle(): int
    {
        $expired = Appointment::query()
            ->where('status', AppointmentStatus::Pending->value)
            ->where('paid_piasters', 0)
            ->whereNotNull('pending_expires_at')
            ->where('pending_expires_at', '<', now())
            ->get();

        $count = 0;
        foreach ($expired as $appointment) {
            $appointment->forceFill([
                'status' => AppointmentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => 'expired',
            ])->save();

            activity()
                ->performedOn($appointment)
                ->withProperties(['cancel_reason' => 'expired'])
                ->log('expired_pending_appointment');

            $count++;
        }

        $this->info("Expired {$count} pending appointment(s).");

        return self::SUCCESS;
    }
}
