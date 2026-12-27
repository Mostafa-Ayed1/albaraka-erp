<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Pages\DoctorFeesReportPage;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Specialty;
use App\Models\User;
use App\Services\BookingService;
use App\Services\CommissionCalculator;
use App\Services\DentalLabService;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

test('doctor share is earned proportionally per payment and subsequent balance payments add their share when paid', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(10, 0));
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'default_commission_percent' => 50, 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. هشام',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 40000, // 400 EGP -> 50% = 200 EGP
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $dayOne = Carbon::now('Africa/Cairo')->toDateString();

    // Unpaid booking
    $appt = app(BookingService::class)->createClinic(
        $doctor,
        $dayOne,
        null,
        'مريض غير دافع',
        '01012345678',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'unpaid'],
        $owner,
    );

    $beforePayReport = app(FinancialReportService::class)->summarize($dayOne, $dayOne);
    expect($beforePayReport['doctors']['total_doctor_share_piasters'])->toBe(0)
        ->and($appt->fresh()->earnedDoctorSharePiasters())->toBe(0);

    $feesPage = Livewire::test(DoctorFeesReportPage::class)
        ->assertSee('لا توجد أتعاب مسجلة في هذه الفترة.');
    expect($feesPage->instance()->rows)->toBeEmpty();

    // Partial payment (100 of 400) on Day 1 -> Doctor earns 50% of paid 100 = 50 EGP only (nothing on unpaid 300)
    app(BookingService::class)->markVisited($appt, false, null, null, null, 'موافقة', $owner);
    app(\App\Services\PaymentService::class)->record(
        $appt->fresh(),
        \App\Enums\PaymentKind::Payment,
        10000,
        PaymentMethod::Cash,
        null,
        null,
        $owner,
    );

    expect($appt->fresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and($appt->fresh()->earnedDoctorSharePiasters())->toBe(5000);

    $afterPartialReport = app(FinancialReportService::class)->summarize($dayOne, $dayOne);
    expect($afterPartialReport['doctors']['total_doctor_share_piasters'])->toBe(5000)
        ->and($afterPartialReport['doctors']['breakdown'][0]['total_center_piasters'])->toBe(5000)
        ->and($afterPartialReport['income']['collected_total_piasters'])->toBe(10000)
        ->and($afterPartialReport['income']['invoiced_total_piasters'])->toBe(40000)
        ->and($afterPartialReport['income']['uncollected_piasters'])->toBe(30000);

    $dayOneFees = Livewire::test(DoctorFeesReportPage::class)
        ->assertSee('د. هشام')
        ->assertSee('100.00')
        ->assertSee('50.00');
    expect($dayOneFees->instance()->rows[0]['gross_piasters'])->toBe(10000)
        ->and($dayOneFees->instance()->rows[0]['due_piasters'])->toBe(5000);

    // Remaining 300 EGP paid on Day 2 (Evening shift) -> adds 150 EGP to Day 2 without changing Day 1
    $this->travelTo(Carbon::today('Africa/Cairo')->addDay()->setTime(18, 0));
    $dayTwo = Carbon::now('Africa/Cairo')->toDateString();

    app(\App\Services\PaymentService::class)->record(
        $appt->fresh(),
        \App\Enums\PaymentKind::Payment,
        30000,
        PaymentMethod::Cash,
        null,
        null,
        $owner,
    );

    expect($appt->fresh()->payment_status)->toBe(PaymentStatus::Paid)
        ->and($appt->fresh()->earnedDoctorSharePiasters())->toBe(20000);

    $dayOneLocked = app(FinancialReportService::class)->summarize($dayOne, $dayOne);
    expect($dayOneLocked['doctors']['total_doctor_share_piasters'])->toBe(5000);

    $dayTwoReport = app(FinancialReportService::class)->summarize($dayTwo, $dayTwo);
    expect($dayTwoReport['income']['collected_total_piasters'])->toBe(30000)
        ->and($dayTwoReport['doctors']['total_doctor_share_piasters'])->toBe(15000);

    $dayTwoFees = Livewire::test(DoctorFeesReportPage::class)
        ->assertSee('د. هشام')
        ->assertSee('300.00')
        ->assertSee('150.00');
    expect($dayTwoFees->instance()->rows[0]['due_piasters'])->toBe(15000);

    $combinedReport = app(FinancialReportService::class)->summarize($dayOne, $dayTwo);
    expect($combinedReport['doctors']['total_doctor_share_piasters'])->toBe(20000)
        ->and($combinedReport['doctors']['breakdown'][0]['total_center_piasters'])->toBe(20000);
});

test('emergency supplies expense and nurse earnings are tracked in expenses and financial cash net', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(11, 0));
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create(['name' => 'طوارئ', 'slug' => 'emergency-' . uniqid(), 'default_commission_percent' => 50, 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. يحيى',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 0,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    $nurse = Employee::query()->create([
        'name' => 'ممرضة نادية',
        'job_title' => 'تمريض',
        'base_salary_piasters' => 300000,
        'is_active' => true,
    ]);

    $today = Carbon::now('Africa/Cairo')->toDateString();

    // 1000 patient cash - 200 supplies (recorded as Expense) - 100 nurse (staff_earnings) = 700 -> 350 doctor / 350 center
    $appt = app(BookingService::class)->createEmergency(
        $doctor,
        $today,
        null,
        'خالد طوارئ',
        '01099998888',
        100000,
        20000,
        'غيار وخياطة',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
        null,
        null,
        $nurse,
        10000,
    );

    $expense = Expense::query()->where('appointment_id', $appt->id)->firstOrFail();
    expect($expense->category)->toBe(ExpenseCategory::Supplies)
        ->and($expense->amount_piasters)->toBe(20000);

    $report = app(FinancialReportService::class)->summarize($today, $today);
    expect($report['income']['collected_total_piasters'])->toBe(100000)
        ->and($report['expenses']['supplies_piasters'])->toBe(20000)
        ->and($report['payroll']['nurse_earnings_piasters'])->toBe(10000)
        ->and($report['doctors']['total_doctor_share_piasters'])->toBe(35000)
        ->and($report['net']['total_outflows_piasters'])->toBe(65000) // 200 + 100 + 350
        ->and($report['net']['net_after_all_piasters'])->toBe(35000); // center share!

    // Updating emergency supplies updates the linked Expense row
    app(DentalLabService::class)->applyEmergencySettlement($appt, 100000, 30000, $doctor, $owner, $nurse, 10000);
    expect((int) Expense::query()->where('appointment_id', $appt->id)->value('amount_piasters'))->toBe(30000);
});

test('commission calculator computes consistent rounded split and appointment direct cost', function (): void {
    $calc = app(CommissionCalculator::class);
    $split = $calc->split(35500, 33);

    expect($split['doctor'] + $split['center'])->toBe(35500)
        ->and($split['doctor'])->toBe(11715);

    $em = $calc->calculateEmergency(100000, 20000, 10000, true);
    expect($em['net'])->toBe(70000)
        ->and($em['doctor'])->toBe(35000)
        ->and($em['center'])->toBe(35000)
        ->and($em['percent'])->toBe(50);
});

test('appointment can be rescheduled and reminders sent for tomorrow', function (): void {
    $this->travelTo(Carbon::today('Africa/Cairo')->setTime(9, 0));
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create(['name' => 'رمد', 'slug' => 'eye-' . uniqid(), 'default_commission_percent' => 50, 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. فريد',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 20000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '10:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    $today = Carbon::now('Africa/Cairo')->toDateString();
    $tomorrow = Carbon::tomorrow('Africa/Cairo')->toDateString();

    $appt = app(BookingService::class)->createClinic(
        $doctor,
        $today,
        null,
        'عمرو رمد',
        '01044445555',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $owner,
    );

    $this->get('/queue-display')->assertNotFound();

    // Reschedule to tomorrow via Filament action
    Livewire::test(ListAppointments::class)
        ->callTableAction('reschedule', $appt, data: [
            'appointment_date' => $tomorrow,
            'doctor_id' => $doctor->id,
            'slot_time' => '18:00',
            'reason' => 'تأجيل بناء على طلب المريض',
        ])
        ->assertHasNoTableActionErrors();

    $appt->refresh();
    expect($appt->appointment_date->toDateString())->toBe($tomorrow)
        ->and($appt->slot_time)->toBe('18:00')
        ->and($appt->status)->toBe(AppointmentStatus::Confirmed)
        ->and(Activity::query()->where('subject_id', $appt->id)->where('description', 'rescheduled_appointment')->exists())->toBeTrue();

    // Reminder command dispatches notification once (idempotent)
    $this->artisan('appointments:send-reminders')->assertSuccessful();
    expect($owner->fresh()->notifications()->count())->toBeGreaterThanOrEqual(1);

    $countBefore = $owner->fresh()->notifications()->count();
    $this->artisan('appointments:send-reminders')->assertSuccessful();
    expect($owner->fresh()->notifications()->count())->toBe($countBefore);
});
