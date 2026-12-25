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
            'type' => AppointmentType::Clinic->value,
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

    Specialty::query()->create([
        'name' => 'الطوارئ',
        'slug' => 'emergency',
        'default_commission_percent' => 45,
        'is_active' => true,
    ]);

    Livewire::test(CreateAppointment::class)
        ->fillForm(['type' => AppointmentType::Emergency->value])
        ->assertFormFieldIsHidden('nurse_id')
        ->assertFormFieldIsHidden('nurse_fee_egp');
});
