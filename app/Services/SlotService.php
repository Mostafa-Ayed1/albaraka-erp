<?php

namespace App\Services;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Setting;
use App\Support\SlotFormatter;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SlotService
{
    public const TIMEZONE = 'Africa/Cairo';

    /**
     * @return Collection<int, array{value: string, label: string, taken: bool}>
     */
    public function availableSlots(Doctor $doctor, Carbon|string $date): Collection
    {
        $now = Carbon::now(self::TIMEZONE);
        $targetDate = ($date instanceof Carbon ? $date->copy() : Carbon::parse($date, self::TIMEZONE))
            ->setTimezone(self::TIMEZONE)
            ->startOfDay();

        $today = $now->copy()->startOfDay();
        $maxDaysAhead = max(1, Setting::getInt('booking_max_days_ahead', 30));
        $maxDate = $today->copy()->addDays($maxDaysAhead);

        if ($targetDate->lt($today) || $targetDate->gt($maxDate)) {
            return collect();
        }

        if (! $doctor->is_available) {
            return collect();
        }

        $dateString = $targetDate->toDateString();

        $isOnTimeOff = $doctor->timeOffs()
            ->whereDate('date_from', '<=', $dateString)
            ->whereDate('date_to', '>=', $dateString)
            ->exists();

        if ($isOnTimeOff) {
            return collect();
        }

        $weekday = SlotFormatter::carbonDayToWeekday($targetDate->dayOfWeek);

        $schedules = $doctor->schedules()
            ->where('weekday', $weekday)
            ->orderBy('start_time')
            ->get();

        if ($schedules->isEmpty()) {
            return collect();
        }

        $takenSlots = Appointment::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $dateString)
            ->where('status', '!=', AppointmentStatus::Cancelled->value)
            ->pluck('slot_time')
            ->flip();

        $leadMinutes = max(0, Setting::getInt('booking_lead_minutes', 60));
        $cutoff = $now->copy()->addMinutes($leadMinutes);
        $isToday = $targetDate->isSameDay($today);

        $slots = collect();
        $seen = [];

        foreach ($schedules as $schedule) {
            $slotMinutes = max(5, (int) $schedule->slot_minutes);
            $cursor = Carbon::createFromFormat('Y-m-d H:i', "{$dateString} {$schedule->start_time}", self::TIMEZONE);
            $end = Carbon::createFromFormat('Y-m-d H:i', "{$dateString} {$schedule->end_time}", self::TIMEZONE);

            if ($end->lte($cursor)) {
                $end->addDay();
            }

            while ($cursor->copy()->addMinutes($slotMinutes)->lte($end)) {
                $value = $cursor->format('H:i');

                if (! isset($seen[$value])) {
                    if (! $isToday || $cursor->gt($cutoff)) {
                        $slots->push([
                            'value' => $value,
                            'label' => SlotFormatter::toArabic12h($value),
                            'taken' => $takenSlots->has($value),
                            'sort_at' => $cursor->getTimestamp(),
                        ]);
                        $seen[$value] = true;
                    }
                }

                $cursor->addMinutes($slotMinutes);
            }
        }

        return $slots
            ->sortBy('sort_at')
            ->map(fn (array $row): array => [
                'value' => $row['value'],
                'label' => $row['label'],
                'taken' => $row['taken'],
            ])
            ->values();
    }
}
