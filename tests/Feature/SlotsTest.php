<?php

use App\Enums\AppointmentSource;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Services\BookingService;
use App\Services\SlotService;
use App\Support\SlotFormatter;
use Carbon\Carbon;

function createDoctorWithDailySchedule(int $feePiasters = 35000, string $start = '17:00', string $end = '21:00'): Doctor
{
    $specialty = Specialty::query()->create([
        'name' => 'باطنة ' . uniqid(),
        'slug' => 'spec-' . uniqid(),
        'icon' => 'stethoscope',
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. اختبار ' . uniqid(),
        'slug' => 'doc-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => $feePiasters,
        'is_available' => true,
    ]);

    for ($day = 0; $day <= 6; $day++) {
        $doctor->schedules()->create([
            'weekday' => $day,
            'start_time' => $start,
            'end_time' => $end,
            'slot_minutes' => 30,
        ]);
    }

    return $doctor;
}

test('past date and beyond max days return no slots', function (): void {
    $doctor = createDoctorWithDailySchedule();
    $service = app(SlotService::class);
    $today = Carbon::now('Africa/Cairo');

    expect($service->availableSlots($doctor, $today->copy()->subDay()))->toBeEmpty();
    expect($service->availableSlots($doctor, $today->copy()->addDays(31)))->toBeEmpty();
    expect($service->availableSlots($doctor, $today->copy()->addDay()))->not->toBeEmpty();
});

test('non-working weekday returns no slots', function (): void {
    $specialty = Specialty::query()->create([
        'name' => 'أطفال',
        'slug' => 'peds-' . uniqid(),
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. سارة',
        'slug' => 'sara-' . uniqid(),
        'title' => 'أخصائية',
        'fee_piasters' => 30000,
        'is_available' => true,
    ]);

    $tomorrow = Carbon::now('Africa/Cairo')->addDay();
    $otherDay = (SlotFormatter::carbonDayToWeekday($tomorrow->dayOfWeek) + 1) % 7;

    $doctor->schedules()->create([
        'weekday' => $otherDay,
        'start_time' => '17:00',
        'end_time' => '21:00',
        'slot_minutes' => 30,
    ]);

    expect(app(SlotService::class)->availableSlots($doctor, $tomorrow))->toBeEmpty();
});

test('time off blocks slots on that date range', function (): void {
    $doctor = createDoctorWithDailySchedule();
    $tomorrow = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $doctor->timeOffs()->create([
        'date_from' => $tomorrow,
        'date_to' => $tomorrow,
        'reason' => 'إجازة',
    ]);

    expect(app(SlotService::class)->availableSlots($doctor, $tomorrow))->toBeEmpty();
});

test('lead time hides near slots today', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 12, 10, 16, 30, 0, 'Africa/Cairo'));

    $doctor = createDoctorWithDailySchedule(35000, '16:00', '19:00');
    $slots = app(SlotService::class)->availableSlots($doctor, Carbon::now('Africa/Cairo'));

    $values = $slots->pluck('value')->all();
    expect($values)->not->toContain('16:00')
        ->not->toContain('16:30')
        ->not->toContain('17:00')
        ->not->toContain('17:30') // 17:30 is exactly 60m away, must be > cutoff
        ->toContain('18:00');

    Carbon::setTestNow();
});

test('cancelled appointment frees the slot', function (): void {
    $doctor = createDoctorWithDailySchedule();
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $appointment = app(BookingService::class)->createClinic(
        $doctor,
        $date,
        '17:00',
        'محمد علي',
        '01012345678',
        AppointmentSource::Website,
    );

    $slotBefore = app(SlotService::class)->availableSlots($doctor, $date)->firstWhere('value', '17:00');
    expect($slotBefore['taken'])->toBeTrue();

    $appointment->forceFill(['status' => \App\Enums\AppointmentStatus::Cancelled])->save();

    $slotAfter = app(SlotService::class)->availableSlots($doctor, $date)->firstWhere('value', '17:00');
    expect($slotAfter['taken'])->toBeFalse();
});
