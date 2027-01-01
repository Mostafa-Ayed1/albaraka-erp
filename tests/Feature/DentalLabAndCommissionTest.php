<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\ItemType;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ServiceType;
use App\Filament\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Filament\Resources\DentalLabs\Pages\ListDentalLabs;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Specialty;
use App\Models\User;
use App\Services\BookingService;
use App\Services\DentalLabService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function makeDentalDoctor(int $feePiasters = 25000): Doctor
{
    $specialty = Specialty::query()->create([
        'name' => 'الأسنان',
        'slug' => 'dentistry-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);

    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. عمر ' . uniqid(),
        'slug' => 'omar-' . uniqid(),
        'title' => 'أخصائي أسنان',
        'fee_piasters' => $feePiasters,
        'commission_percent' => null, // inherits 50% from specialty
        'is_available' => true,
    ]);

    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create([
            'weekday' => $d,
            'start_time' => '17:00',
            'end_time' => '21:00',
            'slot_minutes' => 30,
        ]);
    }

    return $doctor;
}

test('dental booking automatically computes 50/50 split from specialty default commission', function (): void {
    $doctor = makeDentalDoctor(25000); // 250 EGP

    $appt = app(BookingService::class)->createClinic(
        $doctor,
        Carbon::now('Africa/Cairo')->addDay()->toDateString(),
        '17:00',
        'علي محمود',
        '01012345678',
        AppointmentSource::Website,
    );

    expect($appt->doctor_commission_percent)->toBe(50)
        ->and($appt->doctor_share_piasters)->toBe(12500)
        ->and($appt->center_share_piasters)->toBe(12500);
});

test('prosthetic cost is deducted first then remaining is split 50/50 and accumulates on dental lab', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $doctor = makeDentalDoctor(25000);
    $lab = DentalLab::query()->create(['name' => 'معمل النور للتركيبات', 'is_active' => true]);

    $bookingService = app(BookingService::class);
    $labService = app(DentalLabService::class);
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    // Patient 1: 3,000 EGP paid by patient, 2,000 EGP bought from company -> 1,000 profit -> 500 doctor / 500 center (no separate consultation fee)
    $appt1 = $bookingService->createClinic($doctor, $date, '17:00', 'مريض أول', '01011112222');
    $settled1 = $labService->applyDentalSettlement($appt1, 300000, $lab, 200000, 'طربوش زيركون', $owner, 0);

    expect($settled1->total_piasters)->toBe(300000)
        ->and($settled1->prosthetic_cost_piasters)->toBe(200000)
        ->and($settled1->doctor_share_piasters)->toBe(50000)
        ->and($settled1->center_share_piasters)->toBe(50000);

    // Patient 2: 1,000 EGP invoice, 400 EGP prosthetic -> 600 profit -> 300 doctor / 300 center (no separate consultation fee)
    $appt2 = $bookingService->createClinic($doctor, $date, '17:30', 'مريض ثاني', '01033334444');
    $labService->applyDentalSettlement($appt2, 100000, $lab, 40000, 'تركيبة بورسلين', $owner, 0);

    $lab->refresh();
    expect($lab->total_billed_piasters)->toBe(240000) // 2,000 + 400 = 2,400 EGP cumulative
        ->and($lab->total_paid_piasters)->toBe(0)
        ->and($lab->balance_piasters)->toBe(240000);

    // Pay 1,000 EGP to lab
    $labService->recordLabPayment($lab, 100000, PaymentMethod::Instapay, 'TXN-100', 'دفعة أولى', $owner);
    $lab->refresh();

    expect($lab->total_billed_piasters)->toBe(240000)
        ->and($lab->total_paid_piasters)->toBe(100000)
        ->and($lab->balance_piasters)->toBe(140000);

    // Overpayment rejected
    expect(fn () => $labService->recordLabPayment($lab, 150000, PaymentMethod::Cash, null, null, $owner))
        ->toThrow(ValidationException::class);
});

test('cancelling an appointment with prosthetic reverses the charge from dental lab balance', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $doctor = makeDentalDoctor(25000);
    $lab = DentalLab::query()->create(['name' => 'معمل الأمل', 'is_active' => true]);
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    $appt = app(BookingService::class)->createClinic($doctor, $date, '18:00', 'سارة', '01055556666');
    app(DentalLabService::class)->applyDentalSettlement($appt, 150000, $lab, 50000, 'زيركون', $owner);

    expect($lab->fresh()->balance_piasters)->toBe(50000);

    app(BookingService::class)->cancelAppointment($appt, 'اعتذار المريض', 0, null, null, $owner);

    $lab->refresh();
    expect($lab->total_billed_piasters)->toBe(0)
        ->and($lab->balance_piasters)->toBe(0);
});

test('filament lab payment action works cleanly after standalone prosthetic booking', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $doctor = makeDentalDoctor(25000);
    $lab = DentalLab::query()->create(['kind' => PartnerKind::Prosthetic, 'name' => 'شركة السلام للتركيبات', 'is_active' => true]);
    $appt = app(BookingService::class)->createProsthetic(
        $doctor,
        Carbon::now('Africa/Cairo')->addDay()->toDateString(),
        '19:00',
        'طارق',
        '01077778888',
        200000,
        $lab,
        60000,
        'طربوش',
        AppointmentSource::Walkin,
        null,
        null,
        $owner,
    );

    expect($appt->total_piasters)->toBe(200000)
        ->and($appt->doctor_share_piasters)->toBe(70000)
        ->and($appt->center_share_piasters)->toBe(70000)
        ->and($lab->fresh()->balance_piasters)->toBe(60000);

    Livewire::test(ListDentalLabs::class)
        ->callTableAction('pay_lab', $lab, data: [
            'amount_egp' => 250,
            'payment_method' => PaymentMethod::Cash->value,
            'description' => 'دفعة نقدية',
        ])
        ->assertHasNoTableActionErrors();

    $lab->refresh();
    expect($lab->total_billed_piasters)->toBe(60000)
        ->and($lab->total_paid_piasters)->toBe(25000)
        ->and($lab->balance_piasters)->toBe(35000);
});

test('internal lab splits 25% doctor and 75% center', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $doctor = makeDentalDoctor(25000);

    $service = Service::query()->create([
        'type' => ServiceType::Lab,
        'name' => 'CBC',
        'price_piasters' => 40000, // 400 EGP
        'is_active' => true,
    ]);

    $appt = app(BookingService::class)->createLab(
        AppointmentType::Lab,
        [$service->id],
        Carbon::now('Africa/Cairo')->addDay()->toDateString(),
        '09:00',
        'هبة',
        '01099990000',
    );

    $settled = app(DentalLabService::class)->applyLabSettlement(
        $appt,
        40000,
        'internal',
        null,
        0,
        'تحليل داخلي',
        $doctor,
        $owner,
    );

    expect($settled->lab_mode)->toBe('internal')
        ->and($settled->doctor_id)->toBe($doctor->id)
        ->and($settled->doctor_commission_percent)->toBe(25)
        ->and($settled->doctor_share_piasters)->toBe(10000) // 25% of 400 = 100 EGP
        ->and($settled->center_share_piasters)->toBe(30000); // 75% of 400 = 300 EGP
});

test('external lab deducts external cost first, splits remaining 25/75, and accumulates on external lab ledger', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $doctor = makeDentalDoctor(25000);

    $externalLab = DentalLab::query()->create([
        'kind' => PartnerKind::ExternalLab,
        'name' => 'معمل البرج الخارجي',
        'is_active' => true,
    ]);

    $service = Service::query()->create([
        'type' => ServiceType::Lab,
        'name' => 'تحليل هرمونات',
        'price_piasters' => 100000, // 1,000 EGP
        'is_active' => true,
    ]);

    $appt = app(BookingService::class)->createLab(
        AppointmentType::Lab,
        [$service->id],
        Carbon::now('Africa/Cairo')->addDay()->toDateString(),
        '12:00',
        'منى',
        '01088887777',
    );

    // Patient pays 1,000 EGP, external lab cost is 600 EGP -> profit 400 EGP -> 100 doctor (25%) / 300 center (75%)
    $settled = app(DentalLabService::class)->applyLabSettlement(
        $appt,
        100000,
        'external',
        $externalLab,
        60000,
        'تحليل هرمونات خارجي',
        $doctor,
        $owner,
    );

    expect($settled->lab_mode)->toBe('external')
        ->and($settled->prosthetic_cost_piasters)->toBe(60000)
        ->and($settled->doctor_commission_percent)->toBe(25)
        ->and($settled->doctor_share_piasters)->toBe(10000) // 25% of 400
        ->and($settled->center_share_piasters)->toBe(30000); // 75% of 400

    $externalLab->refresh();
    expect($externalLab->total_billed_piasters)->toBe(60000)
        ->and($externalLab->balance_piasters)->toBe(60000);

    app(DentalLabService::class)->recordLabPayment($externalLab, 40000, PaymentMethod::Cash, null, 'دفعة', $owner);
    $externalLab->refresh();
    expect($externalLab->total_paid_piasters)->toBe(40000)
        ->and($externalLab->balance_piasters)->toBe(20000);
});

test('consultation split is calculated separately with its own percentage before prosthetic or lab split', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $doctor = makeDentalDoctor(30000); // 300 EGP consultation
    $lab = DentalLab::query()->create(['kind' => PartnerKind::Prosthetic, 'name' => 'معمل التميز', 'is_active' => true]);

    $appt = app(BookingService::class)->createClinic(
        $doctor,
        Carbon::now('Africa/Cairo')->addDay()->toDateString(),
        '18:30',
        'كريم',
        '01066665555',
    );

    // Total 3,300 EGP: 300 EGP consultation (70% doc = 210, 30% center = 90) + 3,000 prosthetic (2,000 cost -> 1,000 profit -> 500 doc / 500 center)
    $settled = app(DentalLabService::class)->applyDentalSettlement(
        $appt,
        330000,
        $lab,
        200000,
        'زيركون',
        $owner,
        30000,
        70,
    );

    expect($settled->consultation_fee_piasters)->toBe(30000)
        ->and($settled->consultation_commission_percent)->toBe(70)
        ->and($settled->consultation_doctor_share_piasters)->toBe(21000)
        ->and($settled->consultation_center_share_piasters)->toBe(9000)
        ->and($settled->doctor_share_piasters)->toBe(71000) // 210 + 500
        ->and($settled->center_share_piasters)->toBe(59000) // 90 + 500
        ->and($settled->prosthetic_cost_piasters)->toBe(200000);
});

test('standalone prosthetic appointment can be booked without consultation fee via CreateAppointment', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $doctor = makeDentalDoctor(25000);
    $prostheticService = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $doctor->specialty_id,
        'name' => 'طربوش زيركون منفرد',
        'price_piasters' => 300000,
        'is_active' => true,
    ]);
    $lab = DentalLab::query()->create(['kind' => PartnerKind::Prosthetic, 'name' => 'معمل النخبة', 'is_active' => true]);
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $doctor->specialty_id,
            'has_prosthetic_lab' => true,
            'doctor_id' => $doctor->id,
            'appointment_date' => $date,
            'service_lines' => [
                ['service_id' => $prostheticService->id, 'quantity' => 1],
            ],
            'dental_lab_id' => $lab->id,
            'prosthetic_cost_egp' => '2000',
            'patient_name' => 'ياسر',
            'patient_phone' => '01012345678',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appt = \App\Models\Appointment::query()->latest('id')->firstOrFail();

    expect($appt->type)->toBe(AppointmentType::Prosthetic)
        ->and($appt->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appt->consultation_fee_piasters)->toBe(0)
        ->and($appt->total_piasters)->toBe(300000)
        ->and($appt->paid_piasters)->toBe(300000)
        ->and($appt->payment_status)->toBe(PaymentStatus::Paid)
        ->and($appt->prosthetic_cost_piasters)->toBe(200000)
        ->and($appt->doctor_share_piasters)->toBe(50000) // 50% of (3000 - 2000)
        ->and($appt->center_share_piasters)->toBe(50000)
        ->and($appt->items->first()->item_type)->toBe(ItemType::Prosthetic);

    expect($lab->fresh()->balance_piasters)->toBe(200000);
});

test('walkin lab appointment via CreateAppointment uses lab specialty doctor and service prices without external or referring doctor fields', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $labSpec = Specialty::query()->create([
        'name' => 'معمل',
        'slug' => 'maaml',
        'default_commission_percent' => 25,
        'is_active' => true,
    ]);
    $labDoctor = Doctor::query()->create([
        'specialty_id' => $labSpec->id,
        'name' => 'د. محمد جمال',
        'slug' => 'doc-lab-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    $labService = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $labSpec->id,
        'name' => 'تحليل هرمونات',
        'price_piasters' => 100000,
        'is_active' => true,
    ]);
    $date = Carbon::now('Africa/Cairo')->addDay()->toDateString();

    Livewire::test(CreateAppointment::class)
        ->assertFormFieldDoesNotExist('lab_mode')
        ->assertFormFieldDoesNotExist('lab_doctor_id')
        ->assertFormFieldDoesNotExist('external_lab_id')
        ->assertFormFieldDoesNotExist('external_cost_egp')
        ->fillForm([
            'specialty_id' => $labSpec->id,
            'doctor_id' => $labDoctor->id,
            'service_lines' => [
                ['service_id' => $labService->id, 'quantity' => 1],
            ],
            'appointment_date' => $date,
            'patient_name' => 'نورا',
            'patient_phone' => '01022223333',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appt = \App\Models\Appointment::query()->latest('id')->firstOrFail();

    expect($appt->type)->toBe(AppointmentType::Lab)
        ->and($appt->lab_mode)->toBe('internal')
        ->and($appt->doctor_id)->toBe($labDoctor->id)
        ->and($appt->total_piasters)->toBe(100000)
        ->and($appt->doctor_commission_percent)->toBe(25)
        ->and($appt->doctor_share_piasters)->toBe(25000) // 25% of 1000
        ->and($appt->center_share_piasters)->toBe(75000); // 75% of 1000
});

test('emergency clinic deducts supplies cost first and splits remaining 50/50 between doctor and center', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create([
        'name' => 'الطوارئ',
        'slug' => 'emergency',
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. محمد فهمي',
        'slug' => 'doc-em-' . uniqid(),
        'title' => 'أخصائي طوارئ',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);

    $emergencyService = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $spec->id,
        'name' => 'غيار وخياطة جرح',
        'price_piasters' => 40000,
        'is_active' => true,
    ]);
    $suppliesService = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $spec->id,
        'name' => 'مستلزمات غيار وخياطة',
        'price_piasters' => 10000,
        'is_supplies' => true,
        'is_general' => true,
        'is_active' => true,
    ]);

    $date = Carbon::now('Africa/Cairo')->toDateString();

    Livewire::test(CreateAppointment::class)
        ->assertFormFieldDoesNotExist('supplies_cost_egp')
        ->fillForm([
            'specialty_id' => $spec->id,
            'doctor_id' => $doctor->id,
            'service_lines' => [
                ['service_id' => $emergencyService->id, 'quantity' => 1],
                ['service_id' => $suppliesService->id, 'quantity' => 1],
            ],
            'appointment_date' => $date,
            'patient_name' => 'محمود سعيد',
            'patient_phone' => '01055556666',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appt = \App\Models\Appointment::query()->latest('id')->firstOrFail();

    expect($appt->type)->toBe(AppointmentType::Emergency)
        ->and($appt->slot_time)->not->toBeEmpty()
        ->and($appt->total_piasters)->toBe(50000)
        ->and($appt->supplies_cost_piasters)->toBe(10000)
        ->and($appt->doctor_commission_percent)->toBe(50)
        ->and($appt->doctor_share_piasters)->toBe(20000) // 50% of (500 - 100)
        ->and($appt->center_share_piasters)->toBe(30000); // 200 center + 100 billed supplies

    // Adjusting additional supplies cost updates 50/50 shares cleanly (+100 manual on top of 100 billed supplies = 200 supplies, net 300 -> 150 doctor)
    $settled = app(DentalLabService::class)->applyEmergencySettlement(
        $appt,
        50000,
        10000,
        $doctor,
        $owner,
    );

    expect($settled->supplies_cost_piasters)->toBe(20000)
        ->and($settled->doctor_share_piasters)->toBe(15000)
        ->and($settled->center_share_piasters)->toBe(25000);

    // Doctor fees report shows supplies deduction & updated due
    Livewire::test(\App\Filament\Pages\DoctorFeesReportPage::class)
        ->assertOk()
        ->assertSee('د. محمد فهمي')
        ->assertSee('500.00')
        ->assertSee('200.00')
        ->assertSee('300.00')
        ->assertSee('50.00%')
        ->assertSee('150.00');
});

test('reception CreateAppointment books clinic appointments without slot_time and auto-assigns unique minute and queue number', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(11, 15));

    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $this->actingAs($reception);

    $spec = Specialty::query()->create([
        'name' => 'أطفال',
        'slug' => 'peds-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    // Doctor intentionally has NO doctor_schedules
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. سلمى عادل',
        'slug' => 'doc-nosched-' . uniqid(),
        'fee_piasters' => 25000,
        'is_available' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    Livewire::test(CreateAppointment::class)
        ->assertSee('إضافة وطباعة')
        ->assertFormFieldDoesNotExist('slot_time')
        ->fillForm([
            'specialty_id' => $spec->id,
            'doctor_id' => $doctor->id,
            'appointment_date' => $today,
            'patient_name' => 'مريض أول',
            'patient_phone' => '01011112222',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertDispatched('brk-print-receipt');

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $spec->id,
            'doctor_id' => $doctor->id,
            'appointment_date' => $today,
            'patient_name' => 'مريض ثاني',
            'patient_phone' => '01033334444',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appts = \App\Models\Appointment::query()->orderBy('id')->get();
    expect($appts)->toHaveCount(2)
        ->and($appts[0]->slot_time)->toBe('11:15')
        ->and($appts[0]->queue_number)->toBe(1)
        ->and($appts[1]->slot_time)->toBe('11:16')
        ->and($appts[1]->queue_number)->toBe(2);
});

test('dental prosthetic booking and DoctorFeesReportPage use the specialty commission percent instead of hardcoded 50 percent', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $specialty = Specialty::query()->create([
        'name' => 'الأسنان وتجميل الأسنان',
        'slug' => 'dentistry-45-' . uniqid(),
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. بيشوي',
        'slug' => 'doc-45-' . uniqid(),
        'fee_piasters' => 15000,
        'commission_percent' => null,
        'is_available' => true,
    ]);
    $service = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $specialty->id,
        'name' => 'تركيبة 7000',
        'price_piasters' => 700000,
        'is_active' => true,
    ]);
    $lab = DentalLab::query()->create([
        'kind' => PartnerKind::Prosthetic,
        'name' => 'معمل الأسنان',
        'is_active' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $specialty->id,
            'has_prosthetic_lab' => true,
            'doctor_id' => $doctor->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $service->id, 'unit_price_egp' => '7000', 'quantity' => 1],
            ],
            'dental_lab_id' => $lab->id,
            'prosthetic_cost_egp' => '2000',
            'patient_name' => 'مريض',
            'patient_phone' => '01012345678',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appt = \App\Models\Appointment::query()->latest('id')->firstOrFail();

    expect((float) $appt->doctor_commission_percent)->toBe(45.0)
        ->and($appt->doctor_share_piasters)->toBe(225000)
        ->and($appt->center_share_piasters)->toBe(275000);

    Livewire::test(\App\Filament\Pages\DoctorFeesReportPage::class)
        ->assertSee('45.00%')
        ->assertSee('2250.00');
});

test('reception user can create dental prosthetic appointment in CreateAppointment without manage_prosthetics permission', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $this->actingAs($reception);

    $specialty = Specialty::query()->create([
        'name' => 'الأسنان وتجميل الأسنان',
        'slug' => 'dentistry-rec-' . uniqid(),
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. أحمد أسنان',
        'slug' => 'doc-rec-dent-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    $service = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $specialty->id,
        'name' => 'طربوش زيركون',
        'price_piasters' => 250000,
        'is_active' => true,
    ]);
    $lab = DentalLab::query()->create([
        'kind' => PartnerKind::Prosthetic,
        'name' => 'شركة تركيبات',
        'is_active' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $specialty->id,
            'has_prosthetic_lab' => true,
            'doctor_id' => $doctor->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $service->id, 'unit_price_egp' => '2500', 'quantity' => 1],
            ],
            'dental_lab_id' => $lab->id,
            'prosthetic_cost_egp' => '500',
            'patient_name' => 'مريض تركيبة استقبال',
            'patient_phone' => '01088776655',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appt = \App\Models\Appointment::query()->where('patient_name', 'مريض تركيبة استقبال')->firstOrFail();
    expect($appt->type)->toBe(AppointmentType::Prosthetic)
        ->and($appt->total_piasters)->toBe(250000)
        ->and($appt->prosthetic_cost_piasters)->toBe(50000)
        ->and($appt->dental_lab_id)->toBe($lab->id)
        ->and($lab->fresh()->balance_piasters)->toBe(50000);
});
