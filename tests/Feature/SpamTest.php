<?php

use App\Models\Doctor;
use App\Models\Setting;
use App\Models\Specialty;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

function makeBookableDoctor(): Doctor
{
    $specialty = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'sp-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. طارق',
        'slug' => 'tarek-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 30000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    return $doctor;
}

test('honeypot rejects booking submission', function (): void {
    $doctor = makeBookableDoctor();
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $this->postJson('/book/clinic', [
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '17:00',
        'patient_name' => 'سبام',
        'patient_phone' => '01012345678',
        'website_url' => 'https://spam.example.com',
    ])->assertStatus(422);
});

test('per-phone pending limit rejects third booking', function (): void {
    Setting::setValue('max_active_pending_per_phone', 2);
    $doctor = makeBookableDoctor();
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    foreach (['17:00', '17:30'] as $slot) {
        $this->postJson('/book/clinic', [
            'doctor_id' => $doctor->id,
            'appointment_date' => $date,
            'slot_time' => $slot,
            'patient_name' => 'مريض',
            'patient_phone' => '01012345678',
        ])->assertCreated();
    }

    $this->postJson('/book/clinic', [
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '18:00',
        'patient_name' => 'مريض',
        'patient_phone' => '01012345678',
    ])->assertStatus(422);
});

test('invalid turnstile token rejects when turnstile is enabled', function (): void {
    config()->set('services.turnstile.site_key', 'test-site');
    config()->set('services.turnstile.secret_key', 'test-secret');

    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false], 200),
    ]);

    $doctor = makeBookableDoctor();
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $this->postJson('/book/clinic', [
        'doctor_id' => $doctor->id,
        'appointment_date' => $date,
        'slot_time' => '17:00',
        'patient_name' => 'مريض',
        'patient_phone' => '01012345678',
        'cf-turnstile-response' => 'bad-token',
    ])->assertStatus(422);
});
