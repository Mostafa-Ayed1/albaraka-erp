<?php

use App\Enums\AdjustmentKind;
use App\Enums\AppointmentSource;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Filament\Pages\ClinicRevenueReportPage;
use App\Filament\Pages\DoctorFeesReportPage;
use App\Filament\Pages\FinancialReportPage;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Specialty;
use App\Models\User;
use App\Services\BookingService;
use App\Services\DentalLabService;
use App\Services\FinancialReportService;
use App\Services\PayrollService;
use Carbon\Carbon;
use Livewire\Livewire;

test('financial report aggregates income, supplies, external labs, prosthetic companies, doctors, salaries, and advances', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $today = Carbon::now('Africa/Cairo')->toDateString();

    $specialty = Specialty::query()->create([
        'name' => 'الأسنان',
        'slug' => 'dentistry-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. عمر',
        'slug' => 'doc-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 30000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $prostheticLab = DentalLab::query()->create(['kind' => PartnerKind::Prosthetic, 'name' => 'شركة التركيبات', 'is_active' => true]);
    $externalLab = DentalLab::query()->create(['kind' => PartnerKind::ExternalLab, 'name' => 'معمل خارجي', 'is_active' => true]);

    // 1. Standalone prosthetic: patient pays 3,000 EGP (cash), company cost 2,000 EGP -> 500 doctor / 500 center
    app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        '17:00',
        'أحمد',
        '01012345678',
        300000,
        $prostheticLab,
        200000,
        'زيركون',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Pay 1,000 EGP to prosthetic company
    app(DentalLabService::class)->recordLabPayment($prostheticLab, 100000, PaymentMethod::Cash, null, 'دفعة', $owner);

    // 2. External lab charge 600 EGP & pay 400 EGP
    $labAppt = app(BookingService::class)->createClinic($doctor, $today, '17:30', 'سارة', '01022223333', AppointmentSource::Walkin, null, ['choice' => 'full', 'method' => PaymentMethod::Instapay, 'reference' => 'IP-1'], $owner);
    app(DentalLabService::class)->applyLabSettlement($labAppt, 130000, 'external', $externalLab, 60000, 'هرمونات', $doctor, $owner, 30000, 50);
    app(DentalLabService::class)->recordLabPayment($externalLab, 40000, PaymentMethod::Cash, null, 'سداد معمل', $owner);

    // 3. Supplies (800 EGP) + Other Expense (200 EGP)
    Expense::query()->create([
        'category' => ExpenseCategory::Supplies,
        'title' => 'مستلزمات طبية',
        'amount_piasters' => 80000,
        'payment_method' => PaymentMethod::Cash,
        'expense_date' => $today,
        'recorded_by' => $owner->id,
    ]);
    Expense::query()->create([
        'category' => ExpenseCategory::Utilities,
        'title' => 'كهرباء',
        'amount_piasters' => 20000,
        'payment_method' => PaymentMethod::Cash,
        'expense_date' => $today,
        'recorded_by' => $owner->id,
    ]);

    // 4. Employee salary (4,000 EGP) with 500 EGP advance -> 3,500 EGP paid salary + 500 EGP advance
    $emp = Employee::query()->create([
        'name' => 'محمود',
        'job_title' => 'استقبال',
        'base_salary_piasters' => 400000,
        'is_active' => true,
    ]);
    $month = Carbon::now('Africa/Cairo')->format('Y-m');
    $payroll = app(PayrollService::class)->getOrCreateMonthlyPayroll($emp, $month);
    app(PayrollService::class)->recordAdjustment($emp, $month, AdjustmentKind::Advance, 50000, 'سلفة', $today, $owner);
    app(PayrollService::class)->settlePayroll($payroll->fresh(), PaymentMethod::Cash, null, null, $owner);

    $report = app(FinancialReportService::class)->summarize($today, $today);

    // Collected: 3,000 (cash) + 300 (instapay) = 3,300 EGP
    expect($report['income']['collected_total_piasters'])->toBe(330000)
        ->and($report['income']['by_method']['cash']['amount_piasters'])->toBe(300000)
        ->and($report['income']['by_method']['instapay']['amount_piasters'])->toBe(30000)
        ->and($report['expenses']['supplies_piasters'])->toBe(80000)
        ->and($report['expenses']['other_expenses_piasters'])->toBe(20000)
        ->and($report['expenses']['total_expenses_piasters'])->toBe(100000)
        ->and($report['partners']['prosthetic_billed_piasters'])->toBe(200000)
        ->and($report['partners']['prosthetic_paid_piasters'])->toBe(100000)
        ->and($report['partners']['external_lab_billed_piasters'])->toBe(60000)
        ->and($report['partners']['external_lab_paid_piasters'])->toBe(40000)
        ->and($report['doctors']['total_doctor_share_piasters'])->toBe(55769) // 50000 (prosthetic full) + round(25000 * 30000 / 130000) (proportional partial lab) = 55769
        ->and($report['payroll']['salaries_paid_piasters'])->toBe(350000)
        ->and($report['payroll']['advances_piasters'])->toBe(50000);
});

test('financial report page renders for owner and is forbidden for reception', function (): void {
    $owner = User::factory()->create(['name' => 'الإدارة']);
    $owner->assignRole('owner');
    $reception = User::factory()->create(['name' => 'استقبال']);
    $reception->assignRole('reception');

    $this->actingAs($reception);
    expect(FinancialReportPage::canAccess())->toBeFalse()
        ->and($reception->can('viewAny', Expense::class))->toBeTrue();

    $this->actingAs($owner);
    expect(FinancialReportPage::canAccess())->toBeTrue();

    Livewire::test(FinancialReportPage::class)
        ->assertOk()
        ->assertSee('إجمالي الدخل المحصّل')
        ->assertSee('المستلزمات والمصروفات')
        ->assertSee('المرتبات والسلف والجزاءات')
        ->assertSee('شركات التركيبات والمعامل الخارجية');
});

test('clinic revenue report page renders, filters, exports csv for owner and forbids reception', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));

    $owner = User::factory()->create(['name' => 'الإدارة']);
    $owner->assignRole('owner');
    $reception = User::factory()->create(['name' => 'استقبال']);
    $reception->assignRole('reception');

    $specialty = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'internal-' . uniqid(),
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. حسين يوسف',
        'slug' => 'doc-' . uniqid(),
        'title' => 'أخصائي',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $today = Carbon::now('Africa/Cairo')->toDateString();
    app(BookingService::class)->createClinic(
        $doctor,
        $today,
        '17:00',
        'حنان',
        '01012345678',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    $this->actingAs($reception);
    expect(ClinicRevenueReportPage::canAccess())->toBeFalse();

    $this->actingAs($owner);
    expect(ClinicRevenueReportPage::canAccess())->toBeTrue();

    Livewire::test(ClinicRevenueReportPage::class)
        ->assertOk()
        ->assertSee('حنان')
        ->assertSee('د. حسين يوسف')
        ->assertSee('200.00')
        ->set('search', 'لايوجد')
        ->assertDontSee('حنان')
        ->call('resetFilters')
        ->assertSee('حنان')
        ->call('exportExcel')
        ->assertFileDownloaded();
});

test('doctor fees report page renders, calculates net and percentage, exports csv for owner and forbids reception', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));

    $owner = User::factory()->create(['name' => 'الإدارة']);
    $owner->assignRole('owner');
    $reception = User::factory()->create(['name' => 'استقبال']);
    $reception->assignRole('reception');

    $specialty = Specialty::query()->create([
        'name' => 'الأسنان',
        'slug' => 'dentistry-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. منى علي',
        'slug' => 'doc-' . uniqid(),
        'title' => 'أخصائي',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }
    $lab = DentalLab::query()->create(['kind' => PartnerKind::Prosthetic, 'name' => 'شركة الوادي', 'is_active' => true]);

    $today = Carbon::now('Africa/Cairo')->toDateString();
    app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        '17:00',
        'مريض',
        '01012345678',
        300000,
        $lab,
        200000,
        'زيركون',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    $this->actingAs($reception);
    expect(DoctorFeesReportPage::canAccess())->toBeFalse();

    $this->actingAs($owner);
    expect(DoctorFeesReportPage::canAccess())->toBeTrue();

    // Gross 3,000 - Lab deduction 2,000 = Net 1,000 -> 50% -> Due 500
    Livewire::test(DoctorFeesReportPage::class)
        ->assertOk()
        ->assertSee('إجمالي أتعاب الأطباء')
        ->assertSee('د. منى علي')
        ->assertSee('3000.00')
        ->assertSee('2000.00')
        ->assertSee('1000.00')
        ->assertSee('50.00%')
        ->assertSee('500.00')
        ->call('exportExcel')
        ->assertFileDownloaded();
});

test('reports default to today and summarize daily totals cleanly without shift filters', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $today = Carbon::today('Africa/Cairo')->toDateString();

    $specialty = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'internal-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. طارق نبيل',
        'slug' => 'doc-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => 20000, // 200 EGP
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '00:00', 'end_time' => '23:30', 'slot_minutes' => 30]);
    }

    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(8, 30));
    app(BookingService::class)->createClinic(
        $doctor,
        $today,
        '10:00',
        'مريض أول',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(16, 30));
    app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        '18:00',
        'مريض ثان',
        '01033333333',
        40000, // 400 EGP
        null,
        0,
        'إجراء إضافي',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Instapay, 'reference' => 'IP-EV'],
        $owner,
        null,
        null,
        true,
        'إجراء بدون تكلفة معمل',
    );

    $service = app(FinancialReportService::class);
    $full = $service->summarize($today, $today);

    expect($full)->not->toHaveKey('shifts')
        ->and($full['income']['collected_total_piasters'])->toBe(60000)
        ->and($full['doctors']['total_doctor_share_piasters'])->toBe(30000);

    Livewire::test(FinancialReportPage::class)
        ->assertSet('preset', 'today')
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->assertSee('600.00')
        ->assertDontSee('تقسيم اليوم إلى 3 شيفتات');

    Livewire::test(ClinicRevenueReportPage::class)
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->assertSee('مريض أول')
        ->assertSee('مريض ثان')
        ->assertDontSee('الشيفت (8 ساعات)');

    Livewire::test(DoctorFeesReportPage::class)
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->assertSee('600.00')
        ->assertSee('300.00')
        ->assertDontSee('الشيفت (8 ساعات)');
});

test('financial, clinic revenue, and doctor fees reports filter accurately by user account', function (): void {
    $today = Carbon::today('Africa/Cairo')->toDateString();
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));

    $owner = User::factory()->create(['name' => 'الإدارة']);
    $owner->assignRole('owner');

    $userOne = User::factory()->create(['name' => 'موظف شيفت أول']);
    $userOne->assignRole('reception');

    $userTwo = User::factory()->create(['name' => 'موظف شيفت ثان']);
    $userTwo->assignRole('reception');

    $specialty = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'int-user-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. نبيل صالح',
        'slug' => 'doc-u-' . uniqid(),
        'title' => 'أخصائي',
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '08:00', 'end_time' => '23:00', 'slot_minutes' => 30]);
    }

    $extLab = DentalLab::query()->create(['kind' => PartnerKind::ExternalLab, 'name' => 'معمل النيل', 'is_active' => true]);

    // User One: 200 EGP clinic booking (100 doctor share), 30 EGP expense
    app(BookingService::class)->createClinic(
        $doctor,
        $today,
        null,
        'مريض أول',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $userOne,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'مصروف موظف 1',
        'amount_piasters' => 3000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $today,
        'recorded_by' => $userOne->id,
    ]);

    $svc400 = \App\Models\Service::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'كشف وإجراء خاص',
        'price_piasters' => 40000,
        'is_active' => true,
        'is_general' => false,
    ]);

    // User Two: 400 EGP clinic booking (200 doctor share), 80 EGP expense, 100 EGP external lab linked to $doctor
    app(BookingService::class)->createClinic(
        $doctor,
        $today,
        null,
        'مريض ثان',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Instapay, 'reference' => 'IP-2'],
        $userTwo,
        null,
        null,
        [['service_id' => $svc400->id, 'quantity' => 1]],
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'مصروف موظف 2',
        'amount_piasters' => 8000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $today,
        'recorded_by' => $userTwo->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 10000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل موظف 2',
        by: $userTwo,
        doctor: $doctor,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    $this->actingAs($owner);

    // 1. FinancialReportPage filtered by User One vs User Two vs All
    $finAll = Livewire::test(FinancialReportPage::class)->assertSee('المستخدم / الحساب:');
    expect($finAll->instance()->report['income']['collected_total_piasters'])->toBe(60000)
        ->and($finAll->instance()->report['expenses']['total_expenses_piasters'])->toBe(11000)
        ->and($finAll->instance()->report['partners']['external_lab_paid_piasters'])->toBe(10000)
        ->and($finAll->instance()->report['doctors']['total_doctor_share_piasters'])->toBe(27500); // 100 + 200 - 25 = 275

    $finU1 = Livewire::test(FinancialReportPage::class)->call('applyUser', (string) $userOne->id);
    expect($finU1->instance()->report['income']['collected_total_piasters'])->toBe(20000)
        ->and($finU1->instance()->report['expenses']['total_expenses_piasters'])->toBe(3000)
        ->and($finU1->instance()->report['partners']['external_lab_paid_piasters'])->toBe(0)
        ->and($finU1->instance()->report['doctors']['total_doctor_share_piasters'])->toBe(10000);

    $finU2 = Livewire::test(FinancialReportPage::class)->call('applyUser', (string) $userTwo->id);
    expect($finU2->instance()->report['income']['collected_total_piasters'])->toBe(40000)
        ->and($finU2->instance()->report['expenses']['total_expenses_piasters'])->toBe(8000)
        ->and($finU2->instance()->report['partners']['external_lab_paid_piasters'])->toBe(10000)
        ->and($finU2->instance()->report['doctors']['total_doctor_share_piasters'])->toBe(17500); // 200 - 25 = 175

    // 2. ClinicRevenueReportPage filtered by User One
    $revU1 = Livewire::test(ClinicRevenueReportPage::class)
        ->set('userId', (string) $userOne->id)
        ->assertSee('مريض أول')
        ->assertDontSee('مريض ثان');
    expect($revU1->instance()->totals['collected_piasters'])->toBe(20000);

    // 3. DoctorFeesReportPage filtered by User One vs User Two
    $feesU1 = Livewire::test(DoctorFeesReportPage::class)->set('userId', (string) $userOne->id);
    expect($feesU1->instance()->totalDuePiasters)->toBe(10000);

    $feesU2 = Livewire::test(DoctorFeesReportPage::class)->set('userId', (string) $userTwo->id);
    expect($feesU2->instance()->totalDuePiasters)->toBe(17500);
});

test('clinic revenue and doctor fees reports support today, week, month, and year presets cleanly', function (): void {
    $now = Carbon::create(2026, 12, 16, 11, 0, 0, 'Africa/Cairo'); // Wednesday in December 2026
    $this->travelTo($now);

    $owner = User::factory()->create(['name' => 'الإدارة']);
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $specialty = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'int-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. طارق',
        'slug' => 'tariq-' . uniqid(),
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);

    // Today (Dec 16): 200 EGP
    app(BookingService::class)->createClinic(
        $doctor,
        '2026-12-16',
        null,
        'مريض اليوم',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Earlier this week (Saturday Dec 12): 200 EGP
    $this->travelTo(Carbon::create(2026, 12, 12, 11, 0, 0, 'Africa/Cairo'));
    app(BookingService::class)->createClinic(
        $doctor,
        '2026-12-12',
        null,
        'مريض الأسبوع',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Earlier this month (Dec 02, before Saturday Dec 12): 200 EGP
    $this->travelTo(Carbon::create(2026, 12, 2, 11, 0, 0, 'Africa/Cairo'));
    app(BookingService::class)->createClinic(
        $doctor,
        '2026-12-02',
        null,
        'مريض الشهر',
        '01033333333',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Earlier this year (Nov 15): 200 EGP
    $this->travelTo(Carbon::create(2026, 11, 15, 11, 0, 0, 'Africa/Cairo'));
    app(BookingService::class)->createClinic(
        $doctor,
        '2026-11-15',
        null,
        'مريض السنة',
        '01044444444',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    $this->travelTo($now);

    $rev = Livewire::test(ClinicRevenueReportPage::class)
        ->assertSee('اليوم')
        ->assertSee('هذا الأسبوع')
        ->assertSee('هذا الشهر')
        ->assertSee('هذه السنة')
        ->assertSee('التخصص')
        ->assertDontSee('المستخدم / الحساب')
        ->assertDontSee('الجهاز / النطاق')
        ->assertSet('preset', 'today')
        ->assertSee('مريض اليوم')
        ->assertDontSee('مريض الأسبوع');
    expect($rev->instance()->totals['collected_piasters'])->toBe(20000);

    $rev->call('applyPreset', 'week')
        ->assertSet('preset', 'week')
        ->assertSet('fromDate', '2026-12-12')
        ->assertSet('toDate', '2026-12-18')
        ->assertSee('مريض اليوم')
        ->assertSee('مريض الأسبوع')
        ->assertDontSee('مريض الشهر');
    expect($rev->instance()->totals['collected_piasters'])->toBe(40000);

    $rev->call('applyPreset', 'month')
        ->assertSet('preset', 'month')
        ->assertSet('fromDate', '2026-12-01')
        ->assertSet('toDate', '2026-12-31')
        ->assertSee('مريض اليوم')
        ->assertSee('مريض الأسبوع')
        ->assertSee('مريض الشهر')
        ->assertDontSee('مريض السنة');
    expect($rev->instance()->totals['collected_piasters'])->toBe(60000);

    $rev->call('applyPreset', 'year')
        ->assertSet('preset', 'year')
        ->assertSet('fromDate', '2026-01-01')
        ->assertSet('toDate', '2026-12-31')
        ->assertSee('مريض السنة');
    expect($rev->instance()->totals['collected_piasters'])->toBe(80000);

    $fees = Livewire::test(DoctorFeesReportPage::class)
        ->assertSee('اليوم')
        ->assertSee('هذا الأسبوع')
        ->assertSee('هذا الشهر')
        ->assertSee('هذه السنة')
        ->assertSee('اسم الدكتور')
        ->assertDontSee('المستخدم / الحساب')
        ->assertDontSee('الجهاز / النطاق')
        ->assertSet('preset', 'today');
    expect($fees->instance()->totalDuePiasters)->toBe(10000);

    $fees->call('applyPreset', 'week')
        ->assertSet('preset', 'week')
        ->assertSet('fromDate', '2026-12-12')
        ->assertSet('toDate', '2026-12-18');
    expect($fees->instance()->totalDuePiasters)->toBe(20000);

    $fees->call('applyPreset', 'month')
        ->assertSet('preset', 'month')
        ->assertSet('fromDate', '2026-12-01')
        ->assertSet('toDate', '2026-12-31');
    expect($fees->instance()->totalDuePiasters)->toBe(30000);

    $fees->call('applyPreset', 'year')
        ->assertSet('preset', 'year')
        ->assertSet('fromDate', '2026-01-01')
        ->assertSet('toDate', '2026-12-31');
    expect($fees->instance()->totalDuePiasters)->toBe(40000);
});
