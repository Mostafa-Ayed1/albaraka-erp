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

test('schedule time options format hours with morning and evening labels and render on doctor form', function (): void {
    $options = \App\Support\SlotFormatter::scheduleTimeOptions();

    expect($options['09:00'])->toBe('09:00 صباحي')
        ->and($options['12:00'])->toBe('12:00 مسائي')
        ->and($options['17:00'])->toBe('05:00 مسائي')
        ->and($options['00:00'])->toBe('12:00 صباحي');

    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'is_active' => true]);

    \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\CreateDoctor::class)
        ->fillForm([
            'specialty_id' => $spec->id,
            'name' => 'د. سامي',
            'fee_piasters' => '300',
            'is_available' => true,
            'schedules' => [
                [
                    'weekday' => 0,
                    'start_time' => '09:00',
                    'end_time' => '17:00',
                    'slot_minutes' => 5,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $schedule = \App\Models\DoctorSchedule::query()->latest('id')->firstOrFail();
    expect($schedule->start_time)->toBe('09:00')
        ->and($schedule->end_time)->toBe('17:00')
        ->and($schedule->slot_minutes)->toBe(5)
        ->and($schedule->doctor->slug)->not->toBeEmpty();

    // DB default when slot_minutes is omitted must also be 5
    $dbDefaultSchedule = \App\Models\DoctorSchedule::query()->create([
        'doctor_id' => $schedule->doctor_id,
        'weekday' => 1,
        'start_time' => '09:00',
        'end_time' => '12:00',
    ])->refresh();
    expect($dbDefaultSchedule->slot_minutes)->toBe(5);
});

test('emergency specialty defaults doctor fee_piasters to 0 and doctor percentage is inherited from specialty', function (): void {
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $emergencySpec = Specialty::query()->create(['name' => 'الطوارئ', 'slug' => 'emergency', 'default_commission_percent' => 50, 'is_active' => true]);
    $normalSpec = Specialty::query()->create(['name' => 'جلدية', 'slug' => 'derm-' . uniqid(), 'default_commission_percent' => 40, 'is_active' => true]);

    // Doctor form no longer has commission_percent field and fee_piasters defaults optionally to 0
    $normalForm = \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\CreateDoctor::class);
    expect($normalForm->instance()->form->getFlatFields())->not->toHaveKey('commission_percent');

    $normalForm->fillForm([
        'specialty_id' => $normalSpec->id,
        'name' => 'د. جلدية',
    ])
        ->call('create')
        ->assertHasNoFormErrors();

    $normalDoc = \App\Models\Doctor::query()->where('name', 'د. جلدية')->firstOrFail();
    expect($normalDoc->fee_piasters)->toBe(0)
        ->and($normalDoc->effectiveCommissionPercent())->toBe(40);

    \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\CreateDoctor::class)
        ->fillForm([
            'specialty_id' => $emergencySpec->id,
            'name' => 'د. طوارئ',
        ])
        ->assertFormSet([
            'fee_piasters' => '0',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $emDoc = \App\Models\Doctor::query()->where('name', 'د. طوارئ')->firstOrFail();
    expect($emDoc->fee_piasters)->toBe(0)
        ->and($emDoc->commission_percent)->toBeNull()
        ->and($emDoc->effectiveCommissionPercent())->toBe(50);

    // Updating the specialty's percentage immediately applies to all doctors in that specialty
    $emergencySpec->update(['default_commission_percent' => 60]);
    expect($emDoc->fresh()->effectiveCommissionPercent())->toBe(60);
});

test('doctor form defaults all seven weekdays and specialty automatically resolves icon and slug without form fields', function (): void {
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $specForm = \Livewire\Livewire::test(\App\Filament\Resources\Specialties\Pages\CreateSpecialty::class);
    $specFields = $specForm->instance()->form->getFlatFields();
    expect($specFields)->not->toHaveKey('slug')
        ->and($specFields)->not->toHaveKey('icon')
        ->and($specFields)->not->toHaveKey('sort_order');

    $specForm->fillForm([
        'name' => 'رمد وعيون',
        'is_active' => true,
    ])->call('create')->assertHasNoFormErrors();

    $eyeSpec = Specialty::query()->where('name', 'رمد وعيون')->firstOrFail();
    expect($eyeSpec->slug)->not->toBeEmpty()
        ->and($eyeSpec->icon)->toBe('visibility')
        ->and($eyeSpec->sort_order)->toBe(1);

    \Livewire\Livewire::test(\App\Filament\Resources\Specialties\Pages\CreateSpecialty::class)
        ->fillForm(['name' => 'قلب وأوعية', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    $cardioSpec = Specialty::query()->where('name', 'قلب وأوعية')->firstOrFail();
    expect($cardioSpec->icon)->toBe('cardiology')
        ->and($cardioSpec->sort_order)->toBe(2);

    $docForm = \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\CreateDoctor::class);
    $docFields = $docForm->instance()->form->getFlatFields();
    expect($docFields)->not->toHaveKey('slug');

    $docForm->fillForm([
        'specialty_id' => $eyeSpec->id,
        'name' => 'د. عيون افتراضي',
        'fee_piasters' => '300',
    ])->call('create')->assertHasNoFormErrors();

    $doc = \App\Models\Doctor::query()->where('name', 'د. عيون افتراضي')->firstOrFail();
    expect($doc->slug)->not->toBeEmpty()
        ->and($doc->schedules()->pluck('weekday')->all())->toBe([0, 1, 2, 3, 4, 5, 6]);

    // Quick batch schedule action updates selected days in one click on EditDoctor
    \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\EditDoctor::class, ['record' => $doc->getKey()])
        ->fillForm([
            'quick_days' => [0, 2, 4],
            'quick_start_time' => '17:00',
            'quick_end_time' => '21:00',
            'quick_slot_minutes' => 15,
        ])
        ->callAction(\Filament\Actions\Testing\TestAction::make('applyQuickSchedule')->schemaComponent('quick_schedule_actions', 'form'))
        ->call('save')
        ->assertHasNoFormErrors();

    $mon = $doc->schedules()->where('weekday', 2)->firstOrFail();
    $sun = $doc->schedules()->where('weekday', 1)->firstOrFail();
    expect($mon->start_time)->toBe('17:00')
        ->and($mon->end_time)->toBe('21:00')
        ->and($mon->slot_minutes)->toBe(15)
        ->and($sun->start_time)->toBe('09:00');

    // Delete button appears and works in both DoctorsTable and SpecialtiesTable
    \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\ListDoctors::class)
        ->assertTableActionVisible('delete', $doc)
        ->callTableAction('delete', $doc);
    expect($doc->fresh()->trashed())->toBeTrue();

    \Livewire\Livewire::test(\App\Filament\Resources\Specialties\Pages\ListSpecialties::class)
        ->assertTableActionVisible('delete', $eyeSpec)
        ->callTableAction('delete', $eyeSpec);
    expect($eyeSpec->fresh()->trashed())->toBeTrue();
});

test('specialty commission accepts decimal percentages like 47.5 and calculates exact doctor fees', function (): void {
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    \Livewire\Livewire::test(\App\Filament\Resources\Specialties\Pages\CreateSpecialty::class)
        ->fillForm([
            'name' => 'باطنة كسور',
            'default_commission_percent' => '47.5',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $specialty = Specialty::query()->where('name', 'باطنة كسور')->firstOrFail();
    expect($specialty->default_commission_percent)->toBe(47.5);

    \Livewire\Livewire::test(\App\Filament\Resources\Specialties\Pages\ListSpecialties::class)
        ->assertSee('47.5%');

    \Livewire\Livewire::test(\App\Filament\Resources\Specialties\Pages\EditSpecialty::class, ['record' => $specialty->getKey()])
        ->assertFormSet(['default_commission_percent' => '47.5'])
        ->fillForm(['default_commission_percent' => '47.5'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($specialty->fresh()->default_commission_percent)->toBe(47.5);

    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. نسبة عشرية',
        'slug' => 'doc-dec-' . uniqid(),
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();
    $appt = app(\App\Services\BookingService::class)->createClinic(
        $doctor,
        $today,
        null,
        'مريض عشري',
        '01055667788',
        \App\Enums\AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => \App\Enums\PaymentMethod::Cash],
        $owner,
    );

    expect($appt->doctor_commission_percent)->toBe(47.5)
        ->and($appt->doctor_share_piasters)->toBe(9500)
        ->and($appt->center_share_piasters)->toBe(10500);

    \Livewire\Livewire::test(\App\Filament\Pages\DoctorFeesReportPage::class)
        ->assertSee('47.50%')
        ->assertSee('95.00');
});

test('doctor schedules support overnight end times like 20:00 to 00:00 midnight next day in form and SlotService', function (): void {
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create([
        'name' => 'طوارئ ليلي',
        'slug' => 'spec-night-' . uniqid(),
        'is_active' => true,
    ]);

    \Livewire\Livewire::test(\App\Filament\Resources\Doctors\Pages\CreateDoctor::class)
        ->fillForm([
            'specialty_id' => $spec->id,
            'name' => 'د. شيفت مسائي',
            'is_available' => true,
            'schedules' => [
                [
                    'weekday' => SlotFormatter::carbonDayToWeekday(Carbon::now('Africa/Cairo')->addDay()->dayOfWeek),
                    'start_time' => '20:00',
                    'end_time' => '00:00',
                    'slot_minutes' => 30,
                ],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $doctor = Doctor::query()->where('name', 'د. شيفت مسائي')->firstOrFail();
    $tomorrow = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $slots = app(SlotService::class)->availableSlots($doctor, $tomorrow);
    expect($slots->pluck('value')->all())
        ->toBe(['20:00', '20:30', '21:00', '21:30', '22:00', '22:30', '23:00', '23:30']);

    $afterDay = Carbon::now('Africa/Cairo')->addDays(2);
    $doctor->schedules()->create([
        'weekday' => SlotFormatter::carbonDayToWeekday($afterDay->dayOfWeek),
        'start_time' => '22:00',
        'end_time' => '01:00',
        'slot_minutes' => 60,
    ]);

    $overnightSlots = app(SlotService::class)->availableSlots($doctor, $afterDay->toDateString());
    expect($overnightSlots->pluck('value')->all())
        ->toBe(['22:00', '23:00', '00:00']);
});
