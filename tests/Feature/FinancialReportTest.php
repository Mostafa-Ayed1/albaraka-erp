<?php

use App\Enums\AdjustmentKind;
use App\Enums\AppointmentSource;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Enums\WorkShift;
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
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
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

    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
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

    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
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

test('reports split the day into three 8-hour shifts and compute exact daily total', function (): void {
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

    // Night shift booking + payment (02:00 AM -> 00:00..07:59)
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(0, 30));
    app(BookingService::class)->createClinic(
        $doctor,
        $today,
        '02:00',
        'مريض ليلي',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Morning shift booking + payment (10:00 AM -> 08:00..15:59)
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(8, 30));
    app(BookingService::class)->createClinic(
        $doctor,
        $today,
        '10:00',
        'مريض صباحي',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    // Evening shift booking + payment (18:00 -> 16:00..23:59) with extra 300 EGP procedure
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(16, 30));
    app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        '18:00',
        'مريض مسائي',
        '01033333333',
        40000, // 400 EGP
        null,
        0,
        'إجراء مسائي',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Instapay, 'reference' => 'IP-EV'],
        $owner,
        null,
        null,
        true,
        'إجراء مسائي بدون تكلفة معمل',
    );

    $service = app(FinancialReportService::class);
    $full = $service->summarize($today, $today);

    expect($full['shifts']['is_single_day'])->toBeTrue()
        ->and($full['shifts']['items'][WorkShift::Night->value]['collected_total_piasters'])->toBe(20000)
        ->and($full['shifts']['items'][WorkShift::Morning->value]['collected_total_piasters'])->toBe(20000)
        ->and($full['shifts']['items'][WorkShift::Evening->value]['collected_total_piasters'])->toBe(40000)
        ->and($full['shifts']['total']['collected_total_piasters'])->toBe(80000)
        ->and($full['income']['collected_total_piasters'])->toBe(80000);

    $eveningOnly = $service->summarize($today, $today, WorkShift::Evening);
    expect($eveningOnly['income']['collected_total_piasters'])->toBe(40000)
        ->and($eveningOnly['doctors']['total_doctor_share_piasters'])->toBe(20000);

    Livewire::test(FinancialReportPage::class)
        ->assertSet('preset', 'today')
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->assertSee('توتال اليوم')
        ->assertSee('الشيفت الصباحي')
        ->assertSee('الشيفت المسائي')
        ->assertSee('الشيفت الليلي')
        ->call('applyShift', WorkShift::Evening->value)
        ->assertSee('400.00');

    Livewire::test(ClinicRevenueReportPage::class)
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->assertSee('توتال اليوم (24 ساعة)')
        ->assertSee('مريض صباحي')
        ->assertSee('مريض مسائي')
        ->call('selectShift', WorkShift::Morning->value)
        ->assertSee('مريض صباحي')
        ->assertDontSee('مريض مسائي');

    Livewire::test(DoctorFeesReportPage::class)
        ->assertSet('fromDate', $today)
        ->assertSet('toDate', $today)
        ->assertSee('توتال اليوم (24 ساعة)')
        ->assertSee('400.00')
        ->call('selectShift', WorkShift::Evening->value)
        ->assertSee('200.00');
});
