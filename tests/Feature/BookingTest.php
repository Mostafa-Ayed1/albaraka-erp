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

test('public site hides slot selection and nursing doctors, updates Cairo and Giza branding, and showcases home medical services', function (): void {
    $nursingSpec = Specialty::query()->create([
        'name' => 'التمريض',
        'slug' => 'nursing',
        'fixed_doctor_fee_piasters' => 500,
        'is_active' => true,
    ]);
    $nursePrac = Doctor::query()->create([
        'specialty_id' => $nursingSpec->id,
        'name' => 'ممرضة إيمان',
        'slug' => 'nurse-iman-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    $generalSpec = Specialty::query()->create([
        'name' => 'خدمات عامة',
        'slug' => 'khdmat-aaam',
        'is_active' => true,
    ]);
    $generalDoc = Doctor::query()->create([
        'specialty_id' => $generalSpec->id,
        'name' => 'د. مروة خدمات',
        'slug' => 'doc-general-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    $receptionSpec = Specialty::query()->create([
        'name' => 'استقبال',
        'slug' => 'astkbal',
        'is_active' => true,
    ]);
    $receptionDoc = Doctor::query()->create([
        'specialty_id' => $receptionSpec->id,
        'name' => 'ندى استقبال',
        'slug' => 'doc-reception-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    $radiologySpec = Specialty::query()->create([
        'name' => 'أشعة',
        'slug' => 'ashaa',
        'is_active' => true,
    ]);
    $radiologyDoc = Doctor::query()->create([
        'specialty_id' => $radiologySpec->id,
        'name' => 'د. عصام أشعة',
        'slug' => 'doc-rad-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    \App\Models\Service::query()->create([
        'name' => 'أشعة عادية على الصدر',
        'type' => \App\Enums\ServiceType::Lab,
        'specialty_id' => null,
        'price_piasters' => 15000,
        'is_active' => true,
    ]);

    $clinicSpec = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'int-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doc = Doctor::query()->create([
        'specialty_id' => $clinicSpec->id,
        'name' => 'د. مصطفى فهمي',
        'slug' => 'doc-m-' . uniqid(),
        'fee_piasters' => 25000,
        'is_available' => true,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertSee('baraka-banner.jpeg?v=')
        ->assertDontSee('storage/clinic/baraka.jpeg')
        ->assertDontSee('مكتب الاستقبال الرئيسي')
        ->assertSee('القاهرة والجيزة')
        ->assertSee('Tajawal')
        ->assertDontSee('ابحث باسم الطبيب')
        ->assertSee('كشف منزلي')
        ->assertSee('خدمات التمريض المنزلي')
        ->assertSee('جراحة صغرى منزلية')
        ->assertSee('سونار منزلي')
        ->assertSee('رسم قلب بالمنزل')
        ->assertSee('متابعة الضغط والسكر')
        ->assertDontSee('أشعة منزلية')
        ->assertDontSee('الأشعة')
        ->assertDontSee('أشعة')
        ->assertSee('د. مصطفى فهمي')
        ->assertDontSee('ممرضة إيمان')
        ->assertDontSee('خدمات عامة')
        ->assertDontSee('د. مروة خدمات')
        ->assertDontSee('ندى استقبال')
        ->assertDontSee('د. عصام أشعة')
        ->assertDontSee('فيصل')
        ->assertDontSee('الهرم');

    $this->get(route('specialties.show', $nursingSpec))->assertNotFound();
    $this->get(route('doctors.show', $nursePrac))->assertNotFound();
    $this->get(route('specialties.show', $generalSpec))->assertNotFound();
    $this->get(route('doctors.show', $generalDoc))->assertNotFound();
    $this->get(route('specialties.show', $receptionSpec))->assertNotFound();
    $this->get(route('doctors.show', $receptionDoc))->assertNotFound();
    $this->get(route('specialties.show', $radiologySpec))->assertNotFound();
    $this->get(route('doctors.show', $radiologyDoc))->assertNotFound();

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    \Livewire\Livewire::test(\App\Livewire\PublicBookingForm::class)
        ->assertDontSee('الموعد المتاح')
        ->assertDontSee('الفترة المفضلة')
        ->assertDontSee('ممرضة إيمان')
        ->assertDontSee('خدمات عامة')
        ->assertDontSee('د. مروة خدمات')
        ->assertDontSee('ندى استقبال')
        ->assertDontSee('د. عصام أشعة')
        ->assertDontSee('أشعة عادية على الصدر')
        ->assertDontSee('الأشعة')
        ->assertDontSee('أشعة')
        ->set('specialtyId', $clinicSpec->id)
        ->set('doctorId', $doc->id)
        ->set('appointmentDate', $date)
        ->set('patientName', 'يوسف عادل')
        ->set('patientPhone', '01055554444')
        ->call('submitClinic')
        ->assertHasNoErrors()
        ->assertSee('رقم الدور')
        ->assertSee('#1')
        ->assertSee('كود الحجز');

    $booked = Appointment::query()->where('patient_name', 'يوسف عادل')->firstOrFail();
    expect($booked->queue_number)->toBe(1)
        ->and($booked->slot_time)->not->toBeEmpty();
});

test('specialty consultation fee appears before and after booking and in pending review widget', function (): void {
    $specialty = Specialty::create([
        'name' => 'اختبار سعر الكشف للتخصص',
        'slug' => 'spec-fee-test-' . uniqid(),
        'consultation_fee_piasters' => 25000,
        'is_active' => true,
    ]);

    $doctor = Doctor::create([
        'specialty_id' => $specialty->id,
        'name' => 'د. سلمى محمود',
        'slug' => 'dr-salma-' . uniqid(),
        'fee_piasters' => 0,
        'is_active' => true,
    ]);

    expect($specialty->effectiveFeeLabel())->toContain('250')
        ->and($doctor->onlineFeePiasters())->toBe(25000)
        ->and($doctor->feeFormatted())->toBe('0 ج.م');

    $service = \App\Models\Service::create([
        'specialty_id' => $specialty->id,
        'name' => 'خدمة عيادة داخلية',
        'price_piasters' => 12000,
        'is_active' => true,
    ]);
    $staff = \App\Models\User::factory()->create();
    $walkin = app(\App\Services\BookingService::class)->createClinic(
        $doctor,
        now()->toDateString(),
        null,
        'مريض استقبال',
        '01022223333',
        \App\Enums\AppointmentSource::Walkin,
        null,
        null,
        $staff,
        null,
        null,
        [['service_id' => $service->id, 'quantity' => 1]],
    );
    expect($walkin->total_piasters)->toBe(12000);

    $this->get('/')
        ->assertOk()
        ->assertSee('اختبار سعر الكشف للتخصص')
        ->assertSee('250');

    \Livewire\Livewire::test(\App\Livewire\PublicBookingForm::class)
        ->set('specialtyId', $specialty->id)
        ->assertSee('سعر الكشف المطلوب')
        ->assertSee('250')
        ->set('doctorId', $doctor->id)
        ->set('appointmentDate', now()->addDay()->toDateString())
        ->set('patientName', 'كريم طارق')
        ->set('patientPhone', '01099887766')
        ->call('submitClinic')
        ->assertHasNoErrors()
        ->assertSee('250')
        ->assertSee('كود الحجز');

    $booked = Appointment::query()->where('patient_name', 'كريم طارق')->firstOrFail();
    expect($booked->total_piasters)->toBe(25000);

    $booked->update(['payment_reference_note' => 'INSTA-778899']);

    \Spatie\Permission\Models\Role::findOrCreate('admin');
    $admin = \App\Models\User::factory()->create();
    $admin->assignRole('admin');

    $this->actingAs($admin);

    \Livewire\Livewire::test(\App\Filament\Widgets\LatestPendingAppointments::class)
        ->assertSee('المبلغ المطلوب')
        ->assertSee('كريم طارق')
        ->assertSee('250')
        ->assertSee('INSTA-778899');
});

test('SyncSpecialtyOnlineFeesSeeder populates online specialty consultation fees from services without overwriting existing values', function (): void {
    $internal = Specialty::create([
        'name' => 'الباطنة والجهاز الهضمي',
        'slug' => 'internal-medicine',
        'is_active' => true,
    ]);
    \App\Models\Service::create([
        'code' => '7',
        'specialty_id' => $internal->id,
        'name' => 'كشف باطنه',
        'price_piasters' => 20000,
        'is_active' => true,
    ]);

    $orthopedics = Specialty::create([
        'name' => 'العظام والمفاصل',
        'slug' => 'orthopedics',
        'is_active' => true,
    ]);
    \App\Models\Service::create([
        'code' => '98989',
        'specialty_id' => $orthopedics->id,
        'name' => 'كشف عظام',
        'price_piasters' => 18000,
        'is_active' => true,
    ]);
    \App\Models\Service::create([
        'code' => '13',
        'specialty_id' => $orthopedics->id,
        'name' => 'كشف عظام',
        'price_piasters' => 21000,
        'is_active' => true,
    ]);

    $dentistry = Specialty::create([
        'name' => 'الأسنان وتجميل الأسنان',
        'slug' => 'dentistry',
        'is_active' => true,
    ]);

    $dermatology = Specialty::create([
        'name' => 'الجلدية والتجميل',
        'slug' => 'dermatology',
        'consultation_fee_piasters' => 22000,
        'is_active' => true,
    ]);

    app(\Database\Seeders\SyncSpecialtyOnlineFeesSeeder::class)->run();

    expect($internal->fresh()->consultation_fee_piasters)->toBe(20000)
        ->and($orthopedics->fresh()->consultation_fee_piasters)->toBe(21000)
        ->and($dentistry->fresh()->consultation_fee_piasters)->toBe(7000)
        ->and($dermatology->fresh()->consultation_fee_piasters)->toBe(22000);
});

test('daily doctors schedule appears on public booking page and is controlled from ManageSettings', function (): void {
    $spec = Specialty::create([
        'name' => 'باطنة تجريبي',
        'slug' => 'spec-sched-' . uniqid(),
        'consultation_fee_piasters' => 20000,
        'is_active' => true,
    ]);
    $doctorA = Doctor::create([
        'specialty_id' => $spec->id,
        'name' => 'د. حسن الشاذلي',
        'slug' => 'dr-hassan-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    $doctorB = Doctor::create([
        'specialty_id' => $spec->id,
        'name' => 'د. منال فؤاد',
        'slug' => 'dr-manal-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    // Default fallback populates schedule on public booking page automatically
    $this->get('/')
        ->assertOk()
        ->assertSee('جدول مواعيد الأطباء اليومي')
        ->assertSee('د. حسن الشاذلي')
        ->assertSee('د. منال فؤاد');

    \Spatie\Permission\Models\Permission::findOrCreate('settings.manage');
    $owner = \App\Models\User::factory()->create();
    $owner->givePermissionTo('settings.manage');
    $this->actingAs($owner);

    \Livewire\Livewire::test(\App\Filament\Pages\ManageSettings::class)
        ->set('data.public_schedule_visible', true)
        ->set('data.public_schedule_title', 'جدول عيادات البركة اليومي')
        ->set('data.public_schedule_subtitle', 'مواعيد الأطباء المحدثة')
        ->set('data.public_doctor_schedule_items', [
            [
                'doctor_id' => $doctorA->id,
                'weekdays' => [0, 2, 4],
                'start_time' => '18:00',
                'end_time' => '21:00',
                'note' => 'عيادة مسائية',
                'is_active' => true,
            ],
            [
                'doctor_id' => $doctorB->id,
                'weekdays' => [1, 3],
                'start_time' => '10:00',
                'end_time' => '14:00',
                'note' => '',
                'is_active' => false,
            ],
        ])
        ->call('save')
        ->assertHasNoErrors();

    $responseHtml = $this->get('/')->assertOk()->getContent();
    expect($responseHtml)->toContain('جدول عيادات البركة اليومي')
        ->and($responseHtml)->toContain('مواعيد الأطباء المحدثة')
        ->and($responseHtml)->toContain('06:00 م – 09:00 م')
        ->and($responseHtml)->toContain('عيادة مسائية')
        ->and($responseHtml)->not->toContain('10:00 ص – 02:00 م');

    \Livewire\Livewire::test(\App\Filament\Pages\ManageSettings::class)
        ->set('data.public_schedule_visible', false)
        ->call('save')
        ->assertHasNoErrors();

    $this->get('/')
        ->assertOk()
        ->assertDontSee('جدول عيادات البركة اليومي');
});

test('appointments list can be filtered by specialty for doctor and service-based bookings', function (): void {
    $specCardio = Specialty::create([
        'name' => 'باطنة فلتر',
        'slug' => 'spec-f1-' . uniqid(),
        'is_active' => true,
    ]);
    $specEyes = Specialty::create([
        'name' => 'رمد فلتر',
        'slug' => 'spec-f2-' . uniqid(),
        'is_active' => true,
    ]);

    $docCardio = Doctor::create([
        'specialty_id' => $specCardio->id,
        'name' => 'د. باطنة فلتر',
        'slug' => 'doc-f1-' . uniqid(),
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    $docEyes = Doctor::create([
        'specialty_id' => $specEyes->id,
        'name' => 'د. رمد فلتر',
        'slug' => 'doc-f2-' . uniqid(),
        'fee_piasters' => 18000,
        'is_available' => true,
    ]);

    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();
    $bookingService = app(\App\Services\BookingService::class);
    $apptCardio = $bookingService->createClinic($docCardio, $date, null, 'مريض باطنة فلتر', '01011110001');
    $apptEyes = $bookingService->createClinic($docEyes, $date, null, 'مريض رمد فلتر', '01011110002');

    \Spatie\Permission\Models\Role::findOrCreate('owner');
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    \Livewire\Livewire::test(\App\Filament\Resources\Appointments\Pages\ListAppointments::class)
        ->assertCanSeeTableRecords([$apptCardio, $apptEyes])
        ->filterTable('specialty_id', (string) $specCardio->id)
        ->assertCanSeeTableRecords([$apptCardio])
        ->assertCanNotSeeTableRecords([$apptEyes]);
});
