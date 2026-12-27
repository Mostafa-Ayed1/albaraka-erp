<?php

use App\Enums\AppointmentType;
use App\Enums\PaymentMethod;
use App\Enums\ServiceType;
use App\Filament\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Services\Pages\CreateService;
use App\Filament\Resources\Services\Pages\ListServices;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Service;
use App\Models\Specialty;
use App\Models\User;
use App\Models\Workstation;
use Carbon\Carbon;
use Database\Seeders\ImportServicesFromSheetSeeder;
use Livewire\Livewire;

test('service catalog can be managed in ServiceResource and general specialty services apply to every specialty', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $internal = Specialty::query()->create([
        'name' => 'الباطنة والجهاز الهضمي',
        'slug' => 'internal-medicine',
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $ortho = Specialty::query()->create([
        'name' => 'العظام والمفاصل',
        'slug' => 'orthopedics',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);
    $generalSpec = Specialty::query()->create([
        'name' => 'خدمات عامة',
        'slug' => 'khdmat-aaam',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);

    Livewire::test(CreateService::class)
        ->fillForm([
            'specialty_id' => $internal->id,
            'name' => 'كشف باطنة',
            'price_piasters' => '180',
            'code' => '7',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateService::class)
        ->fillForm([
            'specialty_id' => $generalSpec->id,
            'name' => 'رسم قلب',
            'price_piasters' => '120',
            'code' => '12355',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $orthoService = Service::query()->create([
        'specialty_id' => $ortho->id,
        'name' => 'كشف عظام',
        'price_piasters' => 21000,
        'is_active' => true,
    ]);

    $labSpec = Specialty::query()->create([
        'name' => 'معمل',
        'slug' => 'maaml',
        'default_commission_percent' => 25,
        'is_active' => true,
    ]);
    $radiologySpec = Specialty::query()->create([
        'name' => 'أشعة',
        'slug' => 'ashaa',
        'default_commission_percent' => 25,
        'is_active' => true,
    ]);
    Service::query()->create([
        'specialty_id' => $labSpec->id,
        'name' => 'صورة دم كاملة',
        'price_piasters' => 15000,
        'is_active' => true,
    ]);
    Service::query()->create([
        'specialty_id' => $radiologySpec->id,
        'name' => 'أشعة صدر',
        'price_piasters' => 20000,
        'is_active' => true,
    ]);

    $ecg = Service::query()->where('name', 'رسم قلب')->firstOrFail();
    expect($ecg->is_general)->toBeTrue()
        ->and($ecg->price_piasters)->toBe(12000);

    $forInternal = Service::query()->forSpecialty($internal->id)->pluck('name')->all();
    $forOrtho = Service::query()->forSpecialty($ortho->id)->pluck('name')->all();
    $forLab = Service::query()->forSpecialty($labSpec->id)->pluck('name')->all();
    $forRadiology = Service::query()->forSpecialty($radiologySpec->id)->pluck('name')->all();

    expect($forInternal)->toContain('كشف باطنة')->toContain('رسم قلب')->not->toContain('كشف عظام')
        ->and($forOrtho)->toContain('كشف عظام')->toContain('رسم قلب')->not->toContain('كشف باطنة')
        ->and($forLab)->toBe(['صورة دم كاملة'])
        ->and($forRadiology)->toBe(['أشعة صدر'])
        ->and($orthoService->specialty_id)->toBe($ortho->id);

    Livewire::test(ListServices::class)
        ->assertOk()
        ->assertSee('كشف باطنة')
        ->assertSee('رسم قلب');
});

test('reception CreateAppointment calculates multi-service total with general services and prints items on receipt', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(14, 0));

    $reception = User::factory()->create();
    $reception->assignRole('reception');

    $internal = Specialty::query()->create([
        'name' => 'الباطنة والجهاز الهضمي',
        'slug' => 'internal-medicine',
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $generalSpec = Specialty::query()->create([
        'name' => 'خدمات عامة',
        'slug' => 'khdmat-aaam',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'د. حسين يوسف',
        'slug' => 'hussein-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    // Restricted workstation has ONLY internal specialty, yet general services must still be selectable
    $ws = Workstation::query()->create(['name' => 'جهاز الباطنة', 'is_active' => true]);
    $ws->specialties()->sync([$internal->id]);
    $reception->workstations()->sync([$ws->id]);

    $exam = Service::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'كشف باطنة',
        'price_piasters' => 18000,
        'is_active' => true,
    ]);
    $ecg = Service::query()->create([
        'specialty_id' => $generalSpec->id,
        'name' => 'رسم قلب',
        'price_piasters' => 12000,
        'is_active' => true,
    ]);

    $this->actingAs($reception);
    $today = Carbon::now('Africa/Cairo')->toDateString();

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $internal->id,
            'doctor_id' => $doctor->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $exam->id, 'quantity' => 1],
                ['service_id' => $ecg->id, 'quantity' => 2],
            ],
            'patient_name' => 'حنان محمود',
            'patient_phone' => '01012345678',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertDispatched('brk-print-receipt');

    $appt = Appointment::query()->with('items')->latest('id')->firstOrFail();

    // 180 + (120 * 2) = 420 EGP = 42000 piasters; internal commission 50% = 21000 piasters
    expect($appt->total_piasters)->toBe(42000)
        ->and($appt->paid_piasters)->toBe(42000)
        ->and($appt->doctor_commission_percent)->toBe(50)
        ->and($appt->doctor_share_piasters)->toBe(21000)
        ->and($appt->center_share_piasters)->toBe(21000)
        ->and($appt->items)->toHaveCount(2);

    $this->get(route('appointments.receipt', $appt))
        ->assertOk()
        ->assertSee('كشف باطنة')
        ->assertSee('رسم قلب')
        ->assertSee('420.00');
});

test('ImportServicesFromSheetSeeder imports all 1881 services idempotently and keeps public catalog clean', function (): void {
    $publicPkg = Service::query()->create([
        'type' => ServiceType::Package,
        'name' => 'باقة شاملة',
        'price_piasters' => 50000,
        'is_active' => true,
    ]);

    app(ImportServicesFromSheetSeeder::class)->run();
    app(ImportServicesFromSheetSeeder::class)->run(); // idempotent

    expect(Service::query()->count())->toBe(1882)
        ->and(Service::query()->where('is_general', true)->count())->toBe(24)
        ->and(Service::query()->where('code', '892922228')->firstOrFail()->price_piasters)->toBe(20000)
        ->and(Service::query()->publicCatalog()->pluck('id')->all())->toBe([$publicPkg->id]);
});

test('emergency booking form hides nurse fee fields because nurses use practitioner billing', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $emergency = Specialty::query()->create([
        'name' => 'الطوارئ',
        'slug' => 'emergency',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);

    Livewire::test(CreateAppointment::class)
        ->assertFormFieldDoesNotExist('type')
        ->fillForm(['specialty_id' => $emergency->id])
        ->assertFormFieldDoesNotExist('nurse_id')
        ->assertFormFieldDoesNotExist('nurse_fee_egp')
        ->assertFormFieldDoesNotExist('explicit_zero_cost')
        ->assertFormFieldDoesNotExist('zero_cost_reason');

    $dentistry = Specialty::query()->create([
        'name' => 'الأسنان',
        'slug' => 'dentistry-' . uniqid(),
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);
    $dentist = Doctor::query()->create([
        'specialty_id' => $dentistry->id,
        'name' => 'د. أسنان تست',
        'slug' => 'dent-' . uniqid(),
        'fee_piasters' => 15000,
        'is_available' => true,
    ]);
    $prostheticSvc = Service::query()->create([
        'type' => ServiceType::Clinic,
        'specialty_id' => $dentistry->id,
        'name' => 'حشو تجميلي',
        'price_piasters' => 80000,
        'is_active' => true,
    ]);

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $dentistry->id,
            'has_prosthetic_lab' => true,
            'doctor_id' => $dentist->id,
            'appointment_date' => now('Africa/Cairo')->toDateString(),
            'service_lines' => [
                ['service_id' => $prostheticSvc->id, 'unit_price_egp' => '800', 'quantity' => 1],
            ],
            'prosthetic_cost_egp' => '0',
            'patient_name' => 'مريض أسنان',
            'patient_phone' => '01012345678',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->assertFormFieldDoesNotExist('nurse_id')
        ->assertFormFieldDoesNotExist('nurse_fee_egp')
        ->assertFormFieldDoesNotExist('explicit_zero_cost')
        ->assertFormFieldDoesNotExist('zero_cost_reason')
        ->call('create')
        ->assertHasNoFormErrors();

    $dentalAppt = Appointment::query()->latest('id')->firstOrFail();
    expect($dentalAppt->prosthetic_cost_piasters)->toBe(0)
        ->and($dentalAppt->doctor_share_piasters)->toBe(36000)
        ->and($dentalAppt->center_share_piasters)->toBe(44000);
});

test('nursing specialty awards a fixed 5 EGP fee per case instead of percentage and displays cleanly in DoctorFeesReportPage', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));

    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    Livewire::test(\App\Filament\Resources\Specialties\Pages\CreateSpecialty::class)
        ->fillForm([
            'name' => 'التمريض',
            'fixed_doctor_fee_piasters' => '5',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $nursing = Specialty::query()->where('name', 'التمريض')->firstOrFail();
    expect($nursing->fixed_doctor_fee_piasters)->toBe(500)
        ->and($nursing->default_commission_percent)->toBeNull()
        ->and($nursing->icon)->toBe('medical_services');

    $nursePractitioner = Doctor::query()->create([
        'specialty_id' => $nursing->id,
        'name' => 'م. ابتسام',
        'slug' => 'ebtesam-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    $svcSmall = Service::query()->create([
        'specialty_id' => $nursing->id,
        'name' => 'غيار صغير (تمريض)',
        'price_piasters' => 5000, // 50 EGP
        'is_active' => true,
    ]);
    $svcLarge = Service::query()->create([
        'specialty_id' => $nursing->id,
        'name' => 'تعليق محلول (تمريض)',
        'price_piasters' => 12000, // 120 EGP
        'is_active' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $nursing->id,
            'doctor_id' => $nursePractitioner->id,
            'appointment_date' => $today,
            'service_lines' => [['service_id' => $svcSmall->id, 'quantity' => 1]],
            'patient_name' => 'مريض 1',
            'patient_phone' => '01011112222',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    // Case 2: 120 EGP -> 5 EGP nurse / 115 EGP center
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $nursing->id,
            'doctor_id' => $nursePractitioner->id,
            'appointment_date' => $today,
            'service_lines' => [['service_id' => $svcLarge->id, 'quantity' => 1]],
            'patient_name' => 'مريض 2',
            'patient_phone' => '01033334444',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appts = Appointment::query()->orderBy('id')->get();
    expect($appts)->toHaveCount(2)
        ->and($appts[0]->doctor_share_piasters)->toBe(500)
        ->and($appts[0]->center_share_piasters)->toBe(4500)
        ->and($appts[0]->doctor_commission_percent)->toBeNull()
        ->and($appts[1]->doctor_share_piasters)->toBe(500)
        ->and($appts[1]->center_share_piasters)->toBe(11500)
        ->and($appts[1]->doctor_commission_percent)->toBeNull();

    // Report displays fixed fee label and total due of 10.00 EGP (2 cases * 5 EGP)
    Livewire::test(\App\Filament\Pages\DoctorFeesReportPage::class)
        ->assertOk()
        ->assertSee('م. ابتسام')
        ->assertSee('التمريض')
        ->assertSee('ثابت 5 ج.م / حالة')
        ->assertSee('10.00');
});

test('AddNursingSpecialtySeeder creates nursing specialty and moves emergency staff except kept doctors', function (): void {
    $emergency = Specialty::query()->create([
        'name' => 'الطوارئ',
        'slug' => 'emergency',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);

    foreach (['السيد لاشين (الطوارئ)', 'محمد فهمي', 'محمود فهمي', 'ابتسام', 'ايات'] as $name) {
        Doctor::query()->create([
            'specialty_id' => $emergency->id,
            'name' => $name,
            'slug' => 'doc-' . uniqid(),
            'fee_piasters' => 0,
            'is_available' => true,
        ]);
    }

    Service::query()->create([
        'code' => '42',
        'specialty_id' => $emergency->id,
        'name' => 'تعليق محلول حديد (تمريض)',
        'price_piasters' => 26000,
        'is_active' => true,
    ]);
    Service::query()->create([
        'code' => '40',
        'specialty_id' => $emergency->id,
        'name' => 'تعليق محلول عادي (تمريض)',
        'price_piasters' => 10000,
        'is_active' => true,
    ]);
    Service::query()->create([
        'code' => '30',
        'specialty_id' => $emergency->id,
        'name' => 'غيار صغير (تمريض)',
        'price_piasters' => 5000,
        'is_active' => true,
    ]);
    Service::query()->create([
        'code' => '41',
        'specialty_id' => $emergency->id,
        'name' => 'تعليق محلول حديد (دكتور)',
        'price_piasters' => 26000,
        'is_active' => true,
    ]);

    app(\Database\Seeders\AddNursingSpecialtySeeder::class)->run();

    $nursing = Specialty::query()->where('name', 'التمريض')->firstOrFail();

    expect($nursing->fixed_doctor_fee_piasters)->toBe(500)
        ->and($nursing->default_commission_percent)->toBeNull()
        ->and(Doctor::query()->where('specialty_id', $emergency->id)->orderBy('name')->pluck('name')->all())
        ->toEqualCanonicalizing(['السيد لاشين (الطوارئ)', 'محمد فهمي', 'محمود فهمي'])
        ->and(Doctor::query()->where('specialty_id', $nursing->id)->orderBy('name')->pluck('name')->all())
        ->toEqualCanonicalizing(['ابتسام', 'ايات'])
        ->and(Service::query()->where('specialty_id', $nursing->id)->pluck('price_piasters', 'name')->all())
        ->toEqualCanonicalizing([
            'حقنة' => 2000,
            'كلونه' => 5000,
            'تعليق محلول عادي (تمريض)' => 10000,
            'تعليق محلول حديد (تمريض)' => 30000,
            'غيار صغير (تمريض)' => 5000,
        ])
        ->and(Service::query()->where('code', '41')->firstOrFail()->specialty_id)->toBe($emergency->id);
});

test('supplies services are added to the same invoice without granting any doctor or nursing commission', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(12, 0));

    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $internal = Specialty::query()->create([
        'name' => 'الباطنة والجهاز الهضمي',
        'slug' => 'internal-medicine',
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $nursing = Specialty::query()->create([
        'name' => 'التمريض',
        'slug' => 'nursing',
        'default_commission_percent' => null,
        'fixed_doctor_fee_piasters' => 500,
        'is_active' => true,
    ]);
    $emergency = Specialty::query()->create([
        'name' => 'الطوارئ',
        'slug' => 'emergency',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);

    $docInternal = Doctor::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'د. حسين يوسف',
        'slug' => 'doc-int-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    $nursePrac = Doctor::query()->create([
        'specialty_id' => $nursing->id,
        'name' => 'م. ابتسام',
        'slug' => 'nurse-eb-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    $docEmergency = Doctor::query()->create([
        'specialty_id' => $emergency->id,
        'name' => 'د. محمد فهمي',
        'slug' => 'doc-em-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    $exam = Service::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'كشف باطنة',
        'price_piasters' => 18000,
        'is_active' => true,
    ]);
    $nurseCare = Service::query()->create([
        'specialty_id' => $nursing->id,
        'name' => 'غيار صغير (تمريض)',
        'price_piasters' => 5000,
        'is_active' => true,
    ]);
    $emCare = Service::query()->create([
        'specialty_id' => $emergency->id,
        'name' => 'غيار صغير',
        'price_piasters' => 10000,
        'is_active' => true,
    ]);

    // Existing supplies item under الطوارئ -> AddSuppliesSpecialtySeeder must move it to المستلزمات (0%) + mark is_supplies & is_general
    $supplies10 = Service::query()->create([
        'code' => '95123',
        'specialty_id' => $emergency->id,
        'name' => '10 جنيه مستلزمات',
        'price_piasters' => 1000,
        'is_active' => true,
    ]);
    $supplies30 = Service::query()->create([
        'code' => '29',
        'specialty_id' => $emergency->id,
        'name' => 'مستلزمات غيار صغير',
        'price_piasters' => 3000,
        'is_active' => true,
    ]);

    app(\Database\Seeders\AddSuppliesSpecialtySeeder::class)->run();

    $suppliesSpec = Specialty::query()->where('name', 'المستلزمات')->firstOrFail();
    expect($suppliesSpec->default_commission_percent)->toBe(0)
        ->and($supplies10->fresh()->specialty_id)->toBe($suppliesSpec->id)
        ->and($supplies10->fresh()->is_supplies)->toBeTrue()
        ->and($supplies10->fresh()->is_general)->toBeTrue();

    // Supplies appear alongside Internal Medicine services even though owned by المستلزمات
    expect(Service::query()->forSpecialty($internal->id)->pluck('name')->all())
        ->toContain('كشف باطنة')
        ->toContain('10 جنيه مستلزمات')
        ->toContain('مستلزمات غيار صغير');

    $today = Carbon::now('Africa/Cairo')->toDateString();

    // 1. Clinic booking: 180 exam + 5 * 10 supplies = 230 EGP total; doctor gets 50% of 180 ONLY = 90 EGP
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $internal->id,
            'doctor_id' => $docInternal->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $exam->id, 'quantity' => 1],
                ['service_id' => $supplies10->id, 'quantity' => 5],
            ],
            'patient_name' => 'مريض باطنة بمستلزمات',
            'patient_phone' => '01011112222',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $clinicAppt = Appointment::query()->with('items')->latest('id')->firstOrFail();
    expect($clinicAppt->total_piasters)->toBe(23000)
        ->and($clinicAppt->supplies_cost_piasters)->toBe(5000)
        ->and($clinicAppt->doctor_share_piasters)->toBe(9000)
        ->and($clinicAppt->center_share_piasters)->toBe(14000)
        ->and($clinicAppt->items)->toHaveCount(2)
        ->and($clinicAppt->items->firstWhere('service_id', $supplies10->id)?->is_supplies)->toBeTrue();

    // 2. Supplies ONLY on a nursing practitioner -> fixed 5 EGP fee is NOT granted when only supplies are billed
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $nursing->id,
            'doctor_id' => $nursePrac->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $supplies30->id, 'quantity' => 1],
            ],
            'patient_name' => 'مريض مستلزمات فقط',
            'patient_phone' => '01033334444',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $suppliesOnlyAppt = Appointment::query()->latest('id')->firstOrFail();
    expect($suppliesOnlyAppt->total_piasters)->toBe(3000)
        ->and($suppliesOnlyAppt->doctor_share_piasters)->toBe(0)
        ->and($suppliesOnlyAppt->center_share_piasters)->toBe(3000);

    // 3. Nursing procedure + supplies in same invoice -> nurse gets 5 EGP fixed fee, center keeps rest
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $nursing->id,
            'doctor_id' => $nursePrac->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $nurseCare->id, 'quantity' => 1],
                ['service_id' => $supplies30->id, 'quantity' => 1],
            ],
            'patient_name' => 'مريض تمريض بمستلزمات',
            'patient_phone' => '01055556666',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $nurseWithSupplies = Appointment::query()->latest('id')->firstOrFail();
    expect($nurseWithSupplies->total_piasters)->toBe(8000)
        ->and($nurseWithSupplies->supplies_cost_piasters)->toBe(3000)
        ->and($nurseWithSupplies->doctor_share_piasters)->toBe(500)
        ->and($nurseWithSupplies->center_share_piasters)->toBe(7500);

    // 4. Emergency procedure (100) + supplies item (30) -> doctor gets 45% of 100 ONLY = 45 EGP, center gets 55 + 30 = 85 EGP
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $emergency->id,
            'doctor_id' => $docEmergency->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $emCare->id, 'quantity' => 1],
                ['service_id' => $supplies30->id, 'quantity' => 1],
            ],
            'patient_name' => 'مريض طوارئ بمستلزمات',
            'patient_phone' => '01077778888',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $emAppt = Appointment::query()->latest('id')->firstOrFail();
    expect($emAppt->total_piasters)->toBe(13000)
        ->and($emAppt->supplies_cost_piasters)->toBe(3000)
        ->and($emAppt->doctor_share_piasters)->toBe(4500)
        ->and($emAppt->center_share_piasters)->toBe(8500);

    // 5. Receipt prints both services and total cleanly, and DoctorFeesReportPage shows exact deductions (50.00 -> 180.00 net -> 90.00 due)
    $this->get(route('appointments.receipt', $clinicAppt))
        ->assertOk()
        ->assertSee('كشف باطنة')
        ->assertSee('10 جنيه مستلزمات')
        ->assertSee('230.00');

    Livewire::test(\App\Filament\Pages\DoctorFeesReportPage::class)
        ->assertOk()
        ->assertSee('د. حسين يوسف')
        ->assertSee('230.00')
        ->assertSee('50.00')
        ->assertSee('180.00')
        ->assertSee('90.00')
        ->assertSee('د. محمد فهمي')
        ->assertSee('130.00')
        ->assertSee('45.00');

    // Reception form no longer has supplies_cost_egp dropdown and shows clean "(مستلزمات)" label without doctor-percentage text
    $createComp = Livewire::test(CreateAppointment::class)
        ->assertFormFieldDoesNotExist('supplies_cost_egp')
        ->fillForm(['specialty_id' => $internal->id]);

    $createComp->assertDontSee('بدون نسبة للطبيب');
    $serviceSelect = collect($createComp->instance()->form->getFlatFields())
        ->first(fn ($field, $key): bool => str_ends_with((string) $key, 'service_id'));
    expect($serviceSelect)->not->toBeNull()
        ->and($serviceSelect->getOptions()[$supplies10->id] ?? null)->toBe('10 جنيه مستلزمات — 10 ج.م (مستلزمات) [95123]');

    // Selecting Lab specialty auto-selects its sole lab doctor cleanly without internal/external or referring doctor UI
    $labSpec = Specialty::query()->create([
        'name' => 'معمل',
        'slug' => 'maaml',
        'default_commission_percent' => 25,
        'is_active' => true,
    ]);
    $labDoc = Doctor::query()->create([
        'specialty_id' => $labSpec->id,
        'name' => 'د. محمد جمال',
        'slug' => 'doc-lab-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);

    Livewire::test(CreateAppointment::class)
        ->assertFormFieldDoesNotExist('lab_mode')
        ->assertFormFieldDoesNotExist('lab_doctor_id')
        ->fillForm(['specialty_id' => $labSpec->id])
        ->assertFormSet(['doctor_id' => $labDoc->id]);
});

test('ReplaceTieredServicesSeeder replaces dental, emergency, lab, and supplies with 10 to 20000 EGP tiered lists and preserves other specialties', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $internal = Specialty::query()->create(['name' => 'الباطنة والجهاز الهضمي', 'slug' => 'internal-medicine', 'default_commission_percent' => 50, 'is_active' => true]);
    $dentistry = Specialty::query()->create(['name' => 'الأسنان وتجميل الأسنان', 'slug' => 'dentistry', 'default_commission_percent' => 45, 'is_active' => true]);
    $emergency = Specialty::query()->create(['name' => 'الطوارئ', 'slug' => 'emergency', 'default_commission_percent' => 45, 'is_active' => true]);
    $lab = Specialty::query()->create(['name' => 'معمل', 'slug' => 'maaml', 'default_commission_percent' => 25, 'is_active' => true]);
    $supplies = Specialty::query()->create(['name' => 'المستلزمات', 'slug' => 'supplies', 'default_commission_percent' => 0, 'is_active' => true]);

    $keptInternalService = Service::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'كشف باطنة',
        'price_piasters' => 18000,
        'is_active' => true,
    ]);
    Service::query()->create(['specialty_id' => $dentistry->id, 'name' => 'خدمة أسنان قديمة', 'price_piasters' => 50000, 'is_active' => true]);
    Service::query()->create(['specialty_id' => $emergency->id, 'name' => 'خدمة طوارئ قديمة', 'price_piasters' => 10000, 'is_active' => true]);
    Service::query()->create(['specialty_id' => $lab->id, 'name' => 'تحليل قديم', 'price_piasters' => 15000, 'is_active' => true]);
    Service::query()->create(['specialty_id' => $supplies->id, 'name' => 'مستلزم قديم', 'price_piasters' => 1000, 'is_supplies' => true, 'is_general' => true, 'is_active' => true]);

    app(\Database\Seeders\ReplaceTieredServicesSeeder::class)->run();

    expect(Service::query()->whereKey($keptInternalService->id)->exists())->toBeTrue()
        ->and(Service::query()->where('name', 'خدمة أسنان قديمة')->exists())->toBeFalse()
        ->and(Service::query()->where('name', 'خدمة طوارئ قديمة')->exists())->toBeFalse()
        ->and(Service::query()->where('name', 'تحليل قديم')->exists())->toBeFalse()
        ->and(Service::query()->where('name', 'مستلزم قديم')->exists())->toBeFalse()
        ->and(Service::query()->where('specialty_id', $dentistry->id)->count())->toBe(2000)
        ->and(Service::query()->where('specialty_id', $emergency->id)->count())->toBe(2000)
        ->and(Service::query()->where('specialty_id', $lab->id)->count())->toBe(2000)
        ->and(Service::query()->where('specialty_id', $supplies->id)->count())->toBe(2000);

    $firstEm = Service::query()->where('specialty_id', $emergency->id)->orderBy('price_piasters')->firstOrFail();
    $secondEm = Service::query()->where('specialty_id', $emergency->id)->orderBy('price_piasters')->skip(1)->firstOrFail();
    $lastEm = Service::query()->where('specialty_id', $emergency->id)->orderByDesc('price_piasters')->firstOrFail();

    expect($firstEm->name)->toBe('طوارئ1')
        ->and($firstEm->price_piasters)->toBe(1000)
        ->and($secondEm->name)->toBe('طوارئ2')
        ->and($secondEm->price_piasters)->toBe(2000)
        ->and($lastEm->name)->toBe('طوارئ2000')
        ->and($lastEm->price_piasters)->toBe(2000000);

    $lastSup = Service::query()->where('specialty_id', $supplies->id)->orderByDesc('price_piasters')->firstOrFail();
    expect($lastSup->name)->toBe('مستلزمات2000')
        ->and($lastSup->price_piasters)->toBe(2000000)
        ->and($lastSup->is_supplies)->toBeTrue()
        ->and($lastSup->is_general)->toBeTrue();

    // Verify CreateAppointment sorts emergency 1..2000 numerically and includes supplies2000 within optionsLimit
    $comp = Livewire::test(CreateAppointment::class)->fillForm(['specialty_id' => $emergency->id]);
    $serviceSelect = collect($comp->instance()->form->getFlatFields())
        ->first(fn ($field, $key): bool => str_ends_with((string) $key, 'service_id'));
    $options = $serviceSelect->getOptions();
    $keys = array_keys($options);

    expect($keys[0])->toBe($firstEm->id)
        ->and($keys[1])->toBe($secondEm->id)
        ->and($options[$lastSup->id] ?? null)->not->toBeNull();
});

test('reception CreateAppointment and ExpenseResource combine free typing with quick datalist choices for prices', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create(['name' => 'طوارئ', 'slug' => 'emergency', 'default_commission_percent' => 50, 'is_active' => true]);
    $doc = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. طوارئ حر',
        'slug' => 'doc-free-' . uniqid(),
        'fee_piasters' => 0,
        'is_available' => true,
    ]);
    $service = Service::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'طوارئ1',
        'price_piasters' => 1000,
        'is_active' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    // Staff picks service and types a custom unit price (135.50 EGP) + custom partial payment (75 EGP)
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'specialty_id' => $spec->id,
            'doctor_id' => $doc->id,
            'appointment_date' => $today,
            'service_lines' => [
                ['service_id' => $service->id, 'unit_price_egp' => '135.5', 'quantity' => 2],
            ],
            'patient_name' => 'سمير حر',
            'patient_phone' => '01077889900',
            'payment_choice' => 'partial',
            'amount_egp' => '75',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $appt = Appointment::query()->latest('id')->firstOrFail();
    expect($appt->total_piasters)->toBe(27100) // 135.50 * 2 = 271.00
        ->and($appt->paid_piasters)->toBe(7500)
        ->and($appt->doctor_share_piasters)->toBe(13550);

    // Expense accepts non-multiple custom amounts like 137.50 EGP via CreateExpense
    Livewire::test(\App\Filament\Resources\Expenses\Pages\CreateExpense::class)
        ->fillForm([
            'category' => \App\Enums\ExpenseCategory::PettyCash->value,
            'title' => 'نثرية مخصصة',
            'amount_piasters' => '137.5',
            'payment_method' => PaymentMethod::Cash->value,
            'expense_date' => $today,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(\App\Models\Expense::query()->where('title', 'نثرية مخصصة')->value('amount_piasters'))->toBe(13750);
    expect(\App\Support\Money::egpDatalistOptions(allowZero: true))->toContain('0', '10', '100', '20000');
});
