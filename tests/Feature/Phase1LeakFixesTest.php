<?php

use App\Enums\AdjustmentKind;
use App\Enums\AppointmentSource;
use App\Enums\ItemType;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Specialty;
use App\Models\StaffEarning;
use App\Models\User;
use App\Services\BookingService;
use App\Services\DentalLabService;
use App\Services\PayrollService;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

test('prosthetic settlement rejects silent zero cost and accepts explicit zero cost with reason', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $spec = Specialty::query()->create([
        'name' => 'الأسنان',
        'slug' => 'dental-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. رنا',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 20000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    $today = Carbon::now('Africa/Cairo')->toDateString();

    expect(fn () => app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        null,
        'سعيد',
        '01012345678',
        100000,
        null,
        0,
        'تركيبة',
        AppointmentSource::Walkin,
        null,
        null,
        $owner,
    ))->toThrow(ValidationException::class);

    $appt = app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        null,
        'سعيد',
        '01012345678',
        100000,
        null,
        0,
        'حشو بدون معمل',
        AppointmentSource::Walkin,
        null,
        null,
        $owner,
        null,
        null,
        explicitZeroCost: true,
        zeroCostReason: 'إجراء بدون معمل خارجي',
    );

    expect($appt->explicit_zero_cost)->toBeTrue()
        ->and($appt->zero_cost_reason)->toBe('إجراء بدون معمل خارجي')
        ->and($appt->doctor_share_piasters)->toBe(50000);
});

test('emergency settlement reverses prior dental lab charge and clears dental_lab_id', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $spec = Specialty::query()->create([
        'name' => 'الأسنان والطوارئ',
        'slug' => 'dental-em-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. تامر',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 0,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    $lab = DentalLab::query()->create(['kind' => PartnerKind::Prosthetic, 'name' => 'معمل النيل', 'is_active' => true]);
    $today = Carbon::now('Africa/Cairo')->toDateString();

    $appt = app(BookingService::class)->createProsthetic(
        $doctor,
        $today,
        null,
        'حسام',
        '01055551111',
        200000,
        $lab,
        80000,
        'تركيبة',
        AppointmentSource::Walkin,
        null,
        null,
        $owner,
    );

    expect($lab->fresh()->balance_piasters)->toBe(80000)
        ->and($appt->dental_lab_id)->toBe($lab->id);

    $settled = app(DentalLabService::class)->applyEmergencySettlement(
        $appt,
        150000,
        30000,
        $doctor,
        $owner,
    );

    expect($settled->dental_lab_id)->toBeNull()
        ->and($settled->prosthetic_cost_piasters)->toBe(0)
        ->and($lab->fresh()->balance_piasters)->toBe(0)
        ->and($lab->fresh()->total_billed_piasters)->toBe(0)
        ->and($settled->doctor_share_piasters)->toBe(60000); // 50% of (1500 - 300)
});

test('nurse fee is deducted before split and recorded in staff_earnings', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $spec = Specialty::query()->create([
        'name' => 'الطوارئ',
        'slug' => 'em-' . uniqid(),
        'default_commission_percent' => 50,
        'is_active' => true,
    ]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'د. نبيل',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 0,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    $nurse = Employee::query()->create([
        'name' => 'ممرضة سعاد',
        'job_title' => 'تمريض',
        'base_salary_piasters' => 300000,
        'is_active' => true,
    ]);
    $today = Carbon::now('Africa/Cairo')->toDateString();

    // 1000 EGP total - 200 supplies - 100 nurse = 700 net -> 350 doctor / 350 center
    $appt = app(BookingService::class)->createEmergency(
        $doctor,
        $today,
        null,
        'علي',
        '01022229999',
        100000,
        20000,
        'خياطة جرح',
        AppointmentSource::Walkin,
        null,
        null,
        $owner,
        null,
        null,
        $nurse,
        10000,
    );

    expect($appt->nurse_id)->toBe($nurse->id)
        ->and($appt->nurse_fee_piasters)->toBe(10000)
        ->and($appt->doctor_share_piasters)->toBe(35000)
        ->and($appt->center_share_piasters)->toBe(35000)
        ->and((int) StaffEarning::query()->where('appointment_id', $appt->id)->where('employee_id', $nurse->id)->sum('amount_piasters'))->toBe(10000);

    // Cancelling deletes nurse earnings too
    app(BookingService::class)->cancelAppointment($appt, 'إلغاء', 0, null, null, $owner);
    expect(StaffEarning::query()->where('appointment_id', $appt->id)->count())->toBe(0);
});

test('payroll with negative net salary cannot be settled', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $emp = Employee::query()->create([
        'name' => 'موظف',
        'job_title' => 'إداري',
        'base_salary_piasters' => 100000, // 1,000 EGP
        'is_active' => true,
    ]);
    $month = Carbon::now('Africa/Cairo')->format('Y-m');
    $payroll = app(PayrollService::class)->getOrCreateMonthlyPayroll($emp, $month);

    app(PayrollService::class)->recordAdjustment($emp, $month, AdjustmentKind::Penalty, 150000, 'جزاء كبير', now('Africa/Cairo'), $owner);
    $payroll->refresh();

    expect($payroll->net_salary_piasters)->toBe(-50000);

    expect(fn () => app(PayrollService::class)->settlePayroll($payroll, PaymentMethod::Cash, null, null, $owner))
        ->toThrow(ValidationException::class);

    expect($payroll->fresh()->status)->toBe(PayrollStatus::Draft);
});

test('receipt hides mismatched item lines and shows synced items matching total', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $appt = Appointment::query()->create([
        'booking_code' => 'BRK-888111',
        'type' => 'clinic',
        'source' => 'walkin',
        'status' => 'confirmed',
        'patient_name' => 'مريض الريسيت',
        'patient_phone' => '01012345678',
        'appointment_date' => now('Africa/Cairo')->toDateString(),
        'slot_time' => '12:00',
        'subtotal_piasters' => 50000,
        'total_piasters' => 50000,
    ]);
    AppointmentItem::query()->create([
        'appointment_id' => $appt->id,
        'item_type' => ItemType::Consultation,
        'item_name_snapshot' => 'بند قديم غير مطابق',
        'unit_price_piasters' => 20000,
        'quantity' => 1,
        'line_total_piasters' => 20000,
    ]);

    // When items sum (200) != total (500), receipt omits mismatched itemized block and displays total only
    $this->get(route('appointments.receipt', $appt))
        ->assertOk()
        ->assertDontSee('بند قديم غير مطابق')
        ->assertSee('500.00');

    // Syncing items so sum == total displays itemized breakdown cleanly
    AppointmentItem::query()->create([
        'appointment_id' => $appt->id,
        'item_type' => ItemType::Prosthetic,
        'item_name_snapshot' => 'تركيبة مطابقة',
        'unit_price_piasters' => 30000,
        'quantity' => 1,
        'line_total_piasters' => 30000,
    ]);

    $this->get(route('appointments.receipt', $appt))
        ->assertOk()
        ->assertSee('بند قديم غير مطابق')
        ->assertSee('تركيبة مطابقة')
        ->assertSee('500.00');
});
