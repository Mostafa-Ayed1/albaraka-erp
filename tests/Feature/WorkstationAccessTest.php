<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentType;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Filament\Pages\ClinicRevenueReportPage;
use App\Filament\Pages\DoctorFeesReportPage;
use App\Filament\Pages\FinancialReportPage;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Appointments\Pages\CreateAppointment;
use App\Filament\Resources\Appointments\Pages\ViewAppointment;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Workstations\Pages\CreateWorkstation;
use App\Filament\Resources\Workstations\Pages\ListWorkstations;
use App\Filament\Resources\Workstations\WorkstationResource;
use App\Models\Doctor;
use App\Models\Expense;
use App\Models\Specialty;
use App\Models\User;
use App\Models\Workstation;
use App\Services\BookingService;
use Carbon\Carbon;
use Livewire\Livewire;

test('owner can create workstation with specialties and reception cannot access workstations resource', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
    $reception->assignRole('reception');

    $dental = Specialty::query()->create(['name' => 'الأسنان', 'slug' => 'dental-' . uniqid(), 'is_active' => true]);
    $ortho = Specialty::query()->create(['name' => 'العظام', 'slug' => 'ortho-' . uniqid(), 'is_active' => true]);

    $this->actingAs($reception);
    expect(WorkstationResource::canViewAny())->toBeFalse()
        ->and($reception->can('create', Workstation::class))->toBeFalse();

    $this->actingAs($owner);
    expect(WorkstationResource::canViewAny())->toBeTrue();

    Livewire::test(CreateWorkstation::class)
        ->fillForm([
            'name' => 'جهاز الدور الثاني',
            'floor' => 'الدور الثاني',
            'code' => 'F2-PC1',
            'is_active' => true,
            'specialties' => [$dental->id, $ortho->id],
            'allow_lab' => false,
            'allow_emergency' => false,
            'users' => [$reception->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $ws = Workstation::query()->where('code', 'F2-PC1')->firstOrFail();

    expect($ws->name)->toBe('جهاز الدور الثاني')
        ->and($ws->floor)->toBe('الدور الثاني')
        ->and($ws->allow_lab)->toBeFalse()
        ->and($ws->allow_emergency)->toBeFalse()
        ->and($ws->specialties->pluck('id')->all())->toEqualCanonicalizing([$dental->id, $ortho->id])
        ->and($ws->users->pluck('id')->all())->toBe([$reception->id]);

    Livewire::test(ListWorkstations::class)
        ->assertOk()
        ->assertSee('جهاز الدور الثاني')
        ->assertSee('الدور الثاني');
});

test('owner can assign workstations to a user from UserResource', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $staff = User::factory()->create();
    $staff->assignRole('reception');

    $ws = Workstation::query()->create(['name' => 'جهاز الدور الأول', 'floor' => 'الدور الأول', 'is_active' => true]);

    $this->actingAs($owner);

    Livewire::test(EditUser::class, ['record' => $staff->getKey()])
        ->fillForm([
            'workstations' => [$ws->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($staff->fresh()->workstations->pluck('id')->all())->toBe([$ws->id]);
});

test('reception user restricted to a workstation only accesses and books its assigned clinics', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));

    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $floor2User = User::factory()->create();
    $floor2User->assignRole('reception');
    $unrestrictedReception = User::factory()->create();
    $unrestrictedReception->assignRole('reception');

    $dental = Specialty::query()->create(['name' => 'الأسنان', 'slug' => 'dental-' . uniqid(), 'is_active' => true]);
    $internal = Specialty::query()->create(['name' => 'الباطنة', 'slug' => 'internal-' . uniqid(), 'is_active' => true]);

    $dentalDoc = Doctor::query()->create([
        'specialty_id' => $dental->id,
        'name' => 'د. منى أسنان',
        'slug' => 'doc-d-' . uniqid(),
        'fee_piasters' => 25000,
        'is_available' => true,
    ]);
    $internalDoc = Doctor::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'د. حسين باطنة',
        'slug' => 'doc-i-' . uniqid(),
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);

    $wsFloor2 = Workstation::query()->create([
        'name' => 'جهاز الدور الثاني',
        'floor' => 'الدور الثاني',
        'allow_lab' => false,
        'allow_emergency' => false,
        'is_active' => true,
    ]);
    $wsFloor2->specialties()->sync([$dental->id]);
    $floor2User->workstations()->sync([$wsFloor2->id]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    $dentalAppt = app(BookingService::class)->createClinic(
        $dentalDoc,
        $today,
        null,
        'مريض أسنان',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );
    $internalAppt = app(BookingService::class)->createClinic(
        $internalDoc,
        $today,
        null,
        'مريض باطنة',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Restricted Floor 2 user: sees only dental specialty/doctor and dental appointment
    $this->actingAs($floor2User);

    expect($floor2User->allowedSpecialtyIds())->toBe([$dental->id])
        ->and($floor2User->canAccessAppointment($dentalAppt))->toBeTrue()
        ->and($floor2User->canAccessAppointment($internalAppt))->toBeFalse()
        ->and($floor2User->can('view', $dentalAppt))->toBeTrue()
        ->and($floor2User->can('view', $internalAppt))->toBeFalse()
        ->and(AppointmentResource::getEloquentQuery()->pluck('id')->all())->toBe([$dentalAppt->id]);

    $component = Livewire::test(CreateAppointment::class)
        ->assertDontSee('أشعة وتحاليل')
        ->assertDontSee('سحب منزلي')
        ->assertDontSee('طوارئ');

    $fields = $component->instance()->form->getFlatFields();
    expect(array_keys($fields['type']->getOptions()))->toBe([AppointmentType::Clinic->value, AppointmentType::Prosthetic->value])
        ->and($fields['specialty_id']->getOptions())->toHaveKey($dental->id)->not->toHaveKey($internal->id)
        ->and($fields['doctor_id']->getOptions())->toHaveKey($dentalDoc->id)->not->toHaveKey($internalDoc->id);

    $component->fillForm([
            'type' => AppointmentType::Clinic->value,
            'doctor_id' => $dentalDoc->id,
            'appointment_date' => $today,
            'patient_name' => 'مريض جديد أسنان',
            'patient_phone' => '01033333333',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    // Unauthorized clinic doctor and unauthorized appointment view are blocked
    Livewire::test(CreateAppointment::class)
        ->fillForm([
            'type' => AppointmentType::Clinic->value,
            'doctor_id' => $internalDoc->id,
            'appointment_date' => $today,
            'patient_name' => 'تجاوز',
            'patient_phone' => '01044444444',
            'payment_choice' => 'full',
            'method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasFormErrors(['doctor_id']);

    Livewire::test(ViewAppointment::class, ['record' => $internalAppt->getKey()])
        ->assertNotFound();

    // Owner (even if linked to a restricted workstation) and unrestricted reception see all appointments and clinics
    $owner->workstations()->sync([$wsFloor2->id]);
    $this->actingAs($owner);
    expect($owner->hasWorkstationRestrictions())->toBeFalse()
        ->and($owner->allowedSpecialtyIds())->toBeNull()
        ->and($owner->canAccessAppointment($internalAppt))->toBeTrue()
        ->and(AppointmentResource::getEloquentQuery()->count())->toBe(3);

    $this->actingAs($unrestrictedReception);
    expect(AppointmentResource::getEloquentQuery()->count())->toBe(3);
});

test('reports can be filtered per workstation individually or across the entire system', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(11, 0));

    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $floor1User = User::factory()->create();
    $floor1User->assignRole('reception');
    $floor2User = User::factory()->create();
    $floor2User->assignRole('reception');

    $internal = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'internal-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $dental = Specialty::query()->create([
        'name' => 'أسنان',
        'slug' => 'dental-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);

    $internalDoc = Doctor::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'د. أحمد باطنة',
        'slug' => 'doc-int-' . uniqid(),
        'fee_piasters' => 20000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    $dentalDoc = Doctor::query()->create([
        'specialty_id' => $dental->id,
        'name' => 'د. منى أسنان',
        'slug' => 'doc-den-' . uniqid(),
        'fee_piasters' => 30000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);

    for ($d = 0; $d <= 6; $d++) {
        $internalDoc->schedules()->create(['weekday' => $d, 'start_time' => '09:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
        $dentalDoc->schedules()->create(['weekday' => $d, 'start_time' => '09:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $ws1 = Workstation::query()->create([
        'name' => 'جهاز الدور الأول',
        'floor' => 'الدور الأول',
        'allow_lab' => true,
        'allow_emergency' => false,
        'is_active' => true,
    ]);
    $ws1->specialties()->sync([$internal->id]);
    $ws1->users()->sync([$floor1User->id]);

    $ws2 = Workstation::query()->create([
        'name' => 'جهاز الدور الثاني',
        'floor' => 'الدور الثاني',
        'allow_lab' => false,
        'allow_emergency' => false,
        'is_active' => true,
    ]);
    $ws2->specialties()->sync([$dental->id]);
    $ws2->users()->sync([$floor2User->id]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    app(BookingService::class)->createClinic(
        $internalDoc,
        $today,
        null,
        'مريض باطنة',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $floor1User,
    );

    app(BookingService::class)->createClinic(
        $dentalDoc,
        $today,
        null,
        'مريض أسنان',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $floor2User,
    );

    // Petty cash recorded by floor 2 staff
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'مناديل الدور الثاني',
        'amount_piasters' => 5000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $today,
        'recorded_by' => $floor2User->id,
    ]);

    $this->actingAs($owner);

    // 1. FinancialReportPage: system-wide vs workstation 1 vs workstation 2
    $finAll = Livewire::test(FinancialReportPage::class)
        ->assertOk()
        ->assertSee('كل السيستم (جميع الأجهزة)')
        ->assertSee('جهاز الدور الأول')
        ->assertSee('جهاز الدور الثاني');

    expect($finAll->instance()->report['income']['collected_total_piasters'])->toBe(50000)
        ->and($finAll->instance()->report['doctors']['total_doctor_share_piasters'])->toBe(25000)
        ->and($finAll->instance()->report['expenses']['total_expenses_piasters'])->toBe(5000);

    $finWs1 = Livewire::test(FinancialReportPage::class)
        ->call('applyWorkstation', (string) $ws1->id);

    expect($finWs1->instance()->report['income']['collected_total_piasters'])->toBe(20000)
        ->and($finWs1->instance()->report['doctors']['total_doctor_share_piasters'])->toBe(10000)
        ->and($finWs1->instance()->report['expenses']['total_expenses_piasters'])->toBe(0);

    $finWs2 = Livewire::test(FinancialReportPage::class)
        ->call('applyWorkstation', (string) $ws2->id);

    expect($finWs2->instance()->report['income']['collected_total_piasters'])->toBe(30000)
        ->and($finWs2->instance()->report['doctors']['total_doctor_share_piasters'])->toBe(15000)
        ->and($finWs2->instance()->report['expenses']['total_expenses_piasters'])->toBe(5000);

    // 2. ClinicRevenueReportPage: system-wide vs workstation 2
    $revAll = Livewire::test(ClinicRevenueReportPage::class)->assertOk();
    expect($revAll->instance()->totals['collected_piasters'])->toBe(50000)
        ->and($revAll->instance()->items)->toHaveCount(2);

    $revWs2 = Livewire::test(ClinicRevenueReportPage::class)
        ->set('workstationId', (string) $ws2->id);
    expect($revWs2->instance()->totals['collected_piasters'])->toBe(30000)
        ->and($revWs2->instance()->items)->toHaveCount(1);

    // 3. DoctorFeesReportPage: system-wide vs workstation 1
    $feesAll = Livewire::test(DoctorFeesReportPage::class)->assertOk();
    expect($feesAll->instance()->totalDuePiasters)->toBe(25000)
        ->and($feesAll->instance()->rows)->toHaveCount(2);

    $feesWs1 = Livewire::test(DoctorFeesReportPage::class)
        ->set('workstationId', (string) $ws1->id);
    expect($feesWs1->instance()->totalDuePiasters)->toBe(10000)
        ->and($feesWs1->instance()->rows)->toHaveCount(1)
        ->and($feesWs1->instance()->rows[0]['doctor_id'])->toBe($internalDoc->id);
});
