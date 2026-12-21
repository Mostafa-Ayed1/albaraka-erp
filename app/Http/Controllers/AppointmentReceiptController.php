<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use Illuminate\Contracts\View\View;

class AppointmentReceiptController extends Controller
{
    public function show(Appointment $appointment): View
    {
        abort_unless(auth()->user()?->can('view', $appointment), 403);

        $appointment->loadMissing(['doctor.specialty', 'items']);

        $queueNumber = $appointment->queue_number;

        if ($queueNumber === null) {
            $specialtyId = $appointment->doctor?->specialty_id;

            $queueNumber = Appointment::query()
                ->whereDate('appointment_date', $appointment->appointment_date)
                ->where('status', '!=', AppointmentStatus::Cancelled->value)
                ->when(
                    $specialtyId !== null,
                    fn ($q) => $q->whereHas('doctor', fn ($dq) => $dq->where('specialty_id', $specialtyId)),
                    fn ($q) => $q->whereNull('doctor_id')->where('type', $appointment->type->value),
                )
                ->where('id', '<=', $appointment->id)
                ->count();
        }

        return view('receipts.appointment', [
            'appointment' => $appointment,
            'queueNumber' => max(1, (int) $queueNumber),
        ]);
    }
}
