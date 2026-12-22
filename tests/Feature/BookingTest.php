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
        ->and(PhoneNormalizer::normalize('1038949414'))->toBe('01038949414')
        ->and(PhoneNormalizer::toWhatsApp('01012345678'))->toBe('201012345678')
        ->and(PhoneNormalizer::toWhatsApp('1038949414'))->toBe('201038949414');

    $options = \App\Support\Money::egpSelectOptions();
    expect($options['1000'])->toBe('1000 ج.م')
        ->and($options['10000'])->toBe('10000 ج.م');
});

test('public home page shows 01038949414 as whatsapp number and prescription tab uses it', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('01038949414')
        ->assertSee('https://wa.me/201038949414');

    \Livewire\Livewire::test(\App\Livewire\PublicBookingForm::class)
        ->call('setTab', 'prescription')
        ->set('patientName', 'أحمد علي')
        ->set('patientPhone', '01012345678')
        ->call('submitPrescription')
        ->assertSet('whatsappPrescriptionUrl', fn (?string $url): bool => is_string($url) && str_starts_with($url, 'https://wa.me/201038949414?text='));
});

test('authenticated staff can view printable thermal receipt for an appointment', function (): void {
    $specialty = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. حسين يوسف',
        'slug' => 'doc-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $appt = app(\App\Services\BookingService::class)->createClinic(
        $doctor,
        $date,
        '17:00',
        'أواب عبدالله حسن',
        '01012345678',
    );

    $this->get(route('appointments.receipt', $appt))
        ->assertRedirect();

    $reception = \App\Models\User::factory()->create();
    $reception->assignRole('reception');

    $this->actingAs($reception)
        ->get(route('appointments.receipt', $appt))
        ->assertOk()
        ->assertSee('مركز البركة الطبي')
        ->assertSee('أواب عبدالله حسن')
        ->assertSee($doctor->name)
        ->assertSee('الدور : 1')
        ->assertSee('الخدمات')
        ->assertSee('200.00 ج')
        ->assertSee('شكراً لزيارتكم');
});

test('queue_number starts at 1 per day and per specialty independently', function (): void {
    $specA = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'is_active' => true]);
    $specB = Specialty::query()->create(['name' => 'أسنان', 'slug' => 'dent-' . uniqid(), 'is_active' => true]);

    $docA1 = Doctor::query()->create([
        'specialty_id' => $specA->id,
        'name' => 'د. أ1',
        'slug' => 'da1-' . uniqid(),
        'title' => 'أخصائي',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    $docA2 = Doctor::query()->create([
        'specialty_id' => $specA->id,
        'name' => 'د. أ2',
        'slug' => 'da2-' . uniqid(),
        'title' => 'أخصائي',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    $docB = Doctor::query()->create([
        'specialty_id' => $specB->id,
        'name' => 'د. ب',
        'slug' => 'db-' . uniqid(),
        'title' => 'أخصائي',
        'fee_piasters' => 25000,
        'is_available' => true,
    ]);
    foreach ([$docA1, $docA2, $docB] as $doc) {
        for ($d = 0; $d <= 6; $d++) {
            $doc->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
        }
    }

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();
    $svc = app(\App\Services\BookingService::class);

    $a1 = $svc->createClinic($docA1, $date, '17:00', 'مريض 1', '01011111111');
    $a2 = $svc->createClinic($docA2, $date, '17:30', 'مريض 2', '01022222222');
    $b1 = $svc->createClinic($docB, $date, '17:00', 'مريض 3', '01033333333');

    expect($a1->queue_number)->toBe(1)
        ->and($a2->queue_number)->toBe(2)
        ->and($b1->queue_number)->toBe(1);
});

test('patients list displays specialty and service or consultation for each patient', function (): void {
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create(['name' => 'عظام', 'slug' => 'ortho-' . uniqid(), 'is_active' => true]);
    $doc = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. كريم',
        'slug' => 'karim-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 40000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doc->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();
    app(\App\Services\BookingService::class)->createClinic($doc, $date, '17:00', 'عماد علي', '01099887766');

    \Livewire\Livewire::test(\App\Filament\Resources\Patients\Pages\ListPatients::class)
        ->assertOk()
        ->assertSee('عماد علي')
        ->assertSee('عظام')
        ->assertSee('كشف د. كريم');
});

test('public booking supports cash on site, instapay, and vodafone cash on 01099979901', function (): void {
    $spec = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'is_active' => true]);
    $doc = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. طارق',
        'slug' => 'tarek-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 30000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doc->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    \Livewire\Livewire::test(\App\Livewire\PublicBookingForm::class)
        ->assertSee('نقدي في المكان')
        ->assertSee('إنستاباي')
        ->assertSee('فودافون كاش')
        ->assertSee('01099979901')
        ->set('specialtyId', $spec->id)
        ->set('doctorId', $doc->id)
        ->set('appointmentDate', $date)
        ->set('slotTime', '17:00')
        ->set('patientName', 'كريم محمد')
        ->set('patientPhone', '01012345678')
        ->set('preferredPaymentMethod', 'instapay')
        ->set('paymentReferenceNote', 'IP-998877')
        ->call('submitClinic')
        ->assertHasNoErrors();

    $appt = Appointment::query()->where('patient_name', 'كريم محمد')->firstOrFail();
    expect($appt->preferred_payment_method)->toBe(\App\Enums\PaymentMethod::Instapay)
        ->and($appt->payment_reference_note)->toBe('IP-998877')
        ->and($appt->payment_status)->toBe(\App\Enums\PaymentStatus::Unpaid);

    \Livewire\Livewire::test(\App\Livewire\PublicBookingForm::class)
        ->set('specialtyId', $spec->id)
        ->set('doctorId', $doc->id)
        ->set('appointmentDate', $date)
        ->set('slotTime', '17:30')
        ->set('patientName', 'سامح علي')
        ->set('patientPhone', '01022223333')
        ->set('preferredPaymentMethod', 'cash')
        ->set('paymentReferenceNote', 'IGNORED')
        ->call('submitClinic')
        ->assertHasNoErrors();

    $cashAppt = Appointment::query()->where('patient_name', 'سامح علي')->firstOrFail();
    expect($cashAppt->preferred_payment_method)->toBe(\App\Enums\PaymentMethod::Cash)
        ->and($cashAppt->payment_reference_note)->toBeNull();
});
