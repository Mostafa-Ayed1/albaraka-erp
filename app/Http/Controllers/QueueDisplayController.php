<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Specialty;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class QueueDisplayController extends Controller
{
    public function show(Request $request): View
    {
        $today = Carbon::now('Africa/Cairo')->toDateString();
        $specialtySlug = trim((string) $request->query('specialty', ''));

        $specialties = Specialty::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $activeAppointments = Appointment::query()
            ->with(['doctor.specialty'])
            ->whereDate('appointment_date', $today)
            ->whereIn('status', [AppointmentStatus::Confirmed->value, AppointmentStatus::Visited->value])
            ->when($specialtySlug !== '', function ($q) use ($specialtySlug): void {
                $q->whereHas('doctor.specialty', fn ($sq) => $sq->where('slug', $specialtySlug));
            })
            ->orderBy('queue_number')
            ->orderBy('id')
            ->get();

        $queues = $activeAppointments
            ->groupBy(function (Appointment $appt): string {
                if ($appt->doctor?->specialty) {
                    return 'specialty_' . $appt->doctor->specialty->id;
                }

                return 'type_' . $appt->type->value;
            })
            ->map(function ($group): array {
                /** @var Appointment $first */
                $first = $group->first();
                $clinicName = $first->doctor?->specialty?->name ?? $first->type->getLabel();

                $currentVisited = $group
                    ->where('status', AppointmentStatus::Visited)
                    ->sortByDesc('visited_at')
                    ->first();

                $waiting = $group
                    ->where('status', AppointmentStatus::Confirmed)
                    ->sortBy('queue_number')
                    ->values();

                $current = $currentVisited ?? $waiting->first();

                return [
                    'clinic_name' => $clinicName,
                    'doctor_name' => $current?->doctor?->name ?? $first->doctor?->name,
                    'current_queue' => $current?->queue_number,
                    'current_code' => $current?->booking_code,
                    'current_status' => $current?->status,
                    'waiting' => $waiting
                        ->reject(fn (Appointment $a): bool => $current && $a->id === $current->id)
                        ->take(6)
                        ->map(fn (Appointment $a): array => [
                            'queue_number' => $a->queue_number,
                            'booking_code' => $a->booking_code,
                            'doctor_name' => $a->doctor?->name,
                        ])
                        ->values()
                        ->all(),
                    'waiting_count' => $waiting->count(),
                ];
            })
            ->values()
            ->all();

        return view('public.queue-display', [
            'today' => $today,
            'specialties' => $specialties,
            'selectedSpecialty' => $specialtySlug,
            'queues' => $queues,
        ]);
    }
}
