<?php

use App\Enums\ItemType;
use App\Enums\ServiceType;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Specialty;
use App\Support\PhoneNormalizer;
use Carbon\Carbon;

test('clinic booking creates appointment and consultation item with DB price ignoring client tampered price', function (): void {
    $specialty = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. أحمد',
        'slug' => 'ahmad-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 35000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $res = $this->postJson('/book/clinic', [
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '17:00',
        'patient_name' => 'أحمد محمود',
        'patient_phone' => '01012345678',
        'total_piasters' => 100, // tampered!
    ]);

    $res->assertCreated()
        ->assertJsonPath('total_piasters', 35000);

    $appt = Appointment::query()->firstOrFail();
    expect($appt->total_piasters)->toBe(35000)
        ->and($appt->items)->toHaveCount(1)
        ->and($appt->items->first()->item_type)->toBe(ItemType::Consultation)
        ->and($appt->items->first()->unit_price_piasters)->toBe(35000);
});

test('duplicate slot booking returns 422 and leaves only one active appointment', function (): void {
    $specialty = Specialty::query()->create(['name' => 'عظام', 'slug' => 'ortho-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. كريم',
        'slug' => 'karim-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 40000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $this->postJson('/book/clinic', [
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '18:00',
        'patient_name' => 'مريض أول',
        'patient_phone' => '01011112222',
    ])->assertCreated();

    $this->postJson('/book/clinic', [
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '18:00',
        'patient_name' => 'مريض ثاني',
        'patient_phone' => '01033334444',
    ])->assertStatus(422);

    expect(Appointment::query()->count())->toBe(1);
});

test('db unique active_slot_key blocks double insert even bypassing SlotService', function (): void {
    $specialty = Specialty::query()->create(['name' => 'أسنان', 'slug' => 'dent-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. منى',
        'slug' => 'mona-' . uniqid(),
        'title' => 'أخصائية',
        'fee_piasters' => 25000,
        'is_available' => true,
    ]);
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    Appointment::query()->create([
        'booking_code' => 'BRK-111111',
        'type' => 'clinic',
        'source' => 'website',
        'status' => 'pending',
        'patient_name' => 'أول',
        'patient_phone' => '01012345678',
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '19:00',
        'subtotal_piasters' => 25000,
        'total_piasters' => 25000,
    ]);

    expect(fn () => Appointment::query()->create([
        'booking_code' => 'BRK-222222',
        'type' => 'clinic',
        'source' => 'website',
        'status' => 'pending',
        'patient_name' => 'ثاني',
        'patient_phone' => '01087654321',
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '19:00',
        'subtotal_piasters' => 25000,
        'total_piasters' => 25000,
    ]))->toThrow(\Illuminate\Database\UniqueConstraintViolationException::class);
});

test('lab and home booking calculates server total and ignores tampered totals', function (): void {
    Setting::setValue('home_visit_fee_piasters', 10000);

    $s1 = Service::query()->create([
        'type' => ServiceType::Lab,
        'name' => 'CBC',
        'price_piasters' => 18000,
        'is_active' => true,
    ]);
    $s2 = Service::query()->create([
        'type' => ServiceType::Lab,
        'name' => 'HbA1c',
        'price_piasters' => 22000,
        'is_active' => true,
    ]);

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $res = $this->postJson('/book/lab', [
        'type' => 'home',
        'service_ids' => [$s1->id, $s2->id],
        'appointment_date' => $date,
        'slot_time' => '09:00',
        'patient_name' => 'سارة',
        'patient_phone' => '+20 10 1234 5678',
        'address' => 'فيصل - الجيزة',
        'total_piasters' => 1, // tampered!
    ]);

    $res->assertCreated()
        ->assertJsonPath('total_piasters', 50000);

    $appt = Appointment::query()->firstOrFail();
    expect($appt->patient_phone)->toBe('01012345678')
        ->and($appt->home_visit_fee_piasters)->toBe(10000)
        ->and($appt->subtotal_piasters)->toBe(40000)
        ->and($appt->total_piasters)->toBe(50000);
});

test('phone normalizer converts international and arabic-indic digits', function (): void {
    expect(PhoneNormalizer::normalize('+20 10 1234 5678'))->toBe('01012345678')
        ->and(PhoneNormalizer::normalize('٠١٠١٢٣٤٥٦٧٨'))->toBe('01012345678')
        ->and(PhoneNormalizer::normalize('0020-11-9876-5432'))->toBe('01198765432')
        ->and(PhoneNormalizer::toWhatsApp('01012345678'))->toBe('201012345678');
});
