<?php

use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Filament\Pages\ExternalPaymentsPage;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Models\User;
use Livewire\Livewire;

test('external payments page is accessible by all roles and records lab and prosthetic payments cleanly', function (): void {
    $owner = User::factory()->create(['name' => 'Mostafa Essam']);
    $owner->assignRole('owner');

    $reception = User::factory()->create(['name' => 'mohmed']);
    $reception->assignRole('reception');

    $externalLab = DentalLab::query()->create([
        'kind' => PartnerKind::ExternalLab,
        'name' => 'لاب تو لاب',
        'is_active' => true,
    ]);
    $prostheticCompany = DentalLab::query()->create([
        'kind' => PartnerKind::Prosthetic,
        'name' => 'شركة التركيبات المتحدة',
        'is_active' => true,
    ]);

    $spec = Specialty::query()->create(['name' => 'أسنان', 'slug' => 'dent-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $spec->id,
        'name' => 'محمد جمال',
        'slug' => 'doc-' . uniqid(),
        'fee_piasters' => 20000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);

    // Reception can access and save a payment
    $this->actingAs($reception);
    expect(ExternalPaymentsPage::canAccess())->toBeTrue();

    Livewire::test(ExternalPaymentsPage::class)
        ->assertOk()
        ->assertSee('مدفوعات المعامل الخارجية وشركات التركيبات')
        ->assertSee('سجل المدفوعات')
        ->set('dentalLabId', (string) $externalLab->id)
        ->set('doctorId', (string) $doctor->id)
        ->set('amountEgp', '410')
        ->set('paymentMethod', PaymentMethod::Cash->value)
        ->set('paymentDate', '2026-12-08')
        ->set('notes', 'سداد تحليل خارجي')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('لاب تو لاب')
        ->assertSee('محمد جمال')
        ->assertSee('410.00')
        ->assertSee('2026-12-08')
        ->assertSee('mohmed');

    expect($externalLab->fresh()->total_paid_piasters)->toBe(41000)
        ->and($externalLab->fresh()->balance_piasters)->toBe(0);

    // Owner can also access and pay a prosthetic company
    $this->actingAs($owner);
    expect(ExternalPaymentsPage::canAccess())->toBeTrue();

    Livewire::test(ExternalPaymentsPage::class)
        ->assertOk()
        ->set('dentalLabId', (string) $prostheticCompany->id)
        ->set('doctorId', '')
        ->set('amountEgp', '150')
        ->set('paymentMethod', PaymentMethod::Cash->value)
        ->set('paymentDate', '2026-12-05')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('شركة التركيبات المتحدة')
        ->assertSee('150.00')
        ->assertSee('Mostafa Essam');

    expect($prostheticCompany->fresh()->total_paid_piasters)->toBe(15000);
});

it('deducts 25% of external lab payments from the linked lab doctor fees and auto-selects sole lab doctor', function (): void {
    $owner = \App\Models\User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $labSpecialty = Specialty::query()->create([
        'name' => 'معمل',
        'slug' => 'lab-only',
        'default_commission_percent' => 25,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $labDoctor = Doctor::query()->create([
        'specialty_id' => $labSpecialty->id,
        'name' => 'د. معمل وحيد',
        'slug' => 'lab-sole-doc',
        'title' => 'أخصائي تحاليل',
        'bio' => 'اختبار',
        'fee_piasters' => 0,
        'commission_percent' => 25,
        'is_available' => true,
    ]);

    $patient = \App\Models\Patient::query()->create([
        'name' => 'مريض تحاليل',
        'phone' => '01099887766',
    ]);

    $now = now('Africa/Cairo');
    $appointment = \App\Models\Appointment::query()->create([
        'booking_code' => 'LAB-TEST-01',
        'type' => \App\Enums\AppointmentType::Lab,
        'source' => \App\Enums\AppointmentSource::Walkin,
        'status' => \App\Enums\AppointmentStatus::Visited,
        'patient_id' => $patient->id,
        'doctor_id' => $labDoctor->id,
        'patient_name' => $patient->name,
        'patient_phone' => $patient->phone,
        'appointment_date' => $now->toDateString(),
        'slot_time' => $now->format('H:i'),
        'queue_number' => 1,
        'subtotal_piasters' => 100000,
        'total_piasters' => 100000,
        'doctor_commission_percent' => 25,
        'doctor_share_piasters' => 25000,
        'center_share_piasters' => 75000,
        'paid_piasters' => 100000,
        'payment_status' => \App\Enums\PaymentStatus::Paid,
        'preferred_payment_method' => PaymentMethod::Cash,
        'visited_at' => $now->copy()->utc(),
    ]);

    \App\Models\Payment::create([
        'appointment_id' => $appointment->id,
        'kind' => \App\Enums\PaymentKind::Payment,
        'amount_piasters' => 100000,
        'method' => \App\Enums\PaymentMethod::Cash,
        'paid_at' => $now->copy()->utc(),
        'received_by' => $owner->id,
    ]);

    $externalLab = \App\Models\DentalLab::create([
        'name' => 'معمل الشفاء الخارجي',
        'kind' => \App\Enums\PartnerKind::ExternalLab,
        'is_active' => true,
    ]);

    \Livewire\Livewire::test(\App\Filament\Pages\ExternalPaymentsPage::class)
        ->set('dentalLabId', (string) $externalLab->id)
        ->assertSet('doctorId', (string) $labDoctor->id)
        ->set('amountEgp', '400')
        ->set('paymentMethod', 'cash')
        ->set('paymentDate', $now->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    /** @var \App\Filament\Pages\DoctorFeesReportPage $feesPage */
    $feesPage = app(\App\Filament\Pages\DoctorFeesReportPage::class);
    $feesPage->fromDate = $now->toDateString();
    $feesPage->toDate = $now->toDateString();

    $rows = $feesPage->getRowsProperty();
    expect($rows)->toHaveCount(1);

    $row = $rows[0];
    expect($row['doctor_id'])->toBe($labDoctor->id);
    expect($row['gross_piasters'])->toBe(100000);
    expect($row['lab_deduction_piasters'])->toBe(40000);
    expect($row['net_piasters'])->toBe(60000);
    expect($row['due_piasters'])->toBe(15000);

    $summary = app(\App\Services\FinancialReportService::class)->summarize($now->toDateString(), $now->toDateString());
    expect($summary['doctors']['total_doctor_share_piasters'])->toBe(15000);
    expect($summary['partners']['external_lab_paid_piasters'])->toBe(40000);
    expect($summary['net']['net_after_all_piasters'])->toBe(45000);

    // Next-day standalone external lab payment (0 appointments that day) still shows -25% deduction
    $tomorrow = $now->copy()->addDay();
    app(\App\Services\DentalLabService::class)->recordLabPayment(
        lab: $externalLab,
        amountPiasters: 40000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة مستقلة',
        by: $owner,
        doctor: $labDoctor,
        occurredAt: $tomorrow,
        allowAdvance: true,
    );

    $feesPage->fromDate = $tomorrow->toDateString();
    $feesPage->toDate = $tomorrow->toDateString();
    $nextDayRows = $feesPage->getRowsProperty();
    expect($nextDayRows)->toHaveCount(1);
    expect($nextDayRows[0]['lab_deduction_piasters'])->toBe(40000);
    expect($nextDayRows[0]['due_piasters'])->toBe(-10000);

    // Cancelling that standalone ExternalLab payment reverses the -25% doctor deduction
    $standaloneTx = \App\Models\DentalLabTransaction::query()
        ->where('dental_lab_id', $externalLab->id)
        ->where('kind', \App\Enums\DentalLabTransactionKind::Payment->value)
        ->latest('id')
        ->firstOrFail();

    \Livewire\Livewire::test(\App\Filament\Pages\ExternalPaymentsPage::class)
        ->call('cancelTransaction', $standaloneTx->id);

    expect($feesPage->getRowsProperty())->toHaveCount(0);
});

it('does not deduct prosthetic company payments from doctor fees because prosthetic cost is already deducted on the invoice', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $dentalSpecialty = Specialty::query()->create([
        'name' => 'الأسنان',
        'slug' => 'dentistry-test-' . uniqid(),
        'default_commission_percent' => 45,
        'is_active' => true,
        'sort_order' => 1,
    ]);

    $dentistOne = Doctor::query()->create([
        'specialty_id' => $dentalSpecialty->id,
        'name' => 'د. أسنان أول',
        'slug' => 'dent-one-' . uniqid(),
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);

    $dentistTwo = Doctor::query()->create([
        'specialty_id' => $dentalSpecialty->id,
        'name' => 'د. أسنان ثان',
        'slug' => 'dent-two-' . uniqid(),
        'fee_piasters' => 20000,
        'is_available' => true,
    ]);

    $patient = \App\Models\Patient::query()->create([
        'name' => 'مريض تركيبة',
        'phone' => '01011223344',
    ]);

    $now = now('Africa/Cairo');
    // 7000 EGP invoice - 2000 EGP prosthetic cost = 5000 EGP net -> 45% = 2250 EGP doctor / 2750 EGP center
    $appointment = \App\Models\Appointment::query()->create([
        'booking_code' => 'PROS-TEST-01',
        'type' => \App\Enums\AppointmentType::Prosthetic,
        'source' => \App\Enums\AppointmentSource::Walkin,
        'status' => \App\Enums\AppointmentStatus::Visited,
        'patient_id' => $patient->id,
        'doctor_id' => $dentistOne->id,
        'patient_name' => $patient->name,
        'patient_phone' => $patient->phone,
        'appointment_date' => $now->toDateString(),
        'slot_time' => $now->format('H:i'),
        'queue_number' => 1,
        'subtotal_piasters' => 700000,
        'total_piasters' => 700000,
        'prosthetic_cost_piasters' => 200000,
        'doctor_commission_percent' => 45,
        'doctor_share_piasters' => 225000,
        'center_share_piasters' => 275000,
        'paid_piasters' => 700000,
        'payment_status' => \App\Enums\PaymentStatus::Paid,
        'preferred_payment_method' => PaymentMethod::Cash,
        'visited_at' => $now->copy()->utc(),
    ]);

    \App\Models\Payment::create([
        'appointment_id' => $appointment->id,
        'kind' => \App\Enums\PaymentKind::Payment,
        'amount_piasters' => 700000,
        'method' => PaymentMethod::Cash,
        'paid_at' => $now->copy()->utc(),
        'received_by' => $owner->id,
    ]);

    $prostheticCompany = DentalLab::query()->create([
        'name' => 'شركة التركيبات الحديثة',
        'kind' => PartnerKind::Prosthetic,
        'is_active' => true,
    ]);

    // Paying a prosthetic company succeeds without requiring a doctor and does not deduct from doctor fees even if a doctor is linked
    Livewire::test(ExternalPaymentsPage::class)
        ->set('dentalLabId', (string) $prostheticCompany->id)
        ->assertSet('doctorId', '')
        ->set('amountEgp', '2000')
        ->set('paymentMethod', PaymentMethod::Cash->value)
        ->set('paymentDate', $now->toDateString())
        ->call('save')
        ->assertHasNoErrors();

    /** @var \App\Filament\Pages\DoctorFeesReportPage $feesPage */
    $feesPage = app(\App\Filament\Pages\DoctorFeesReportPage::class);
    $feesPage->fromDate = $now->toDateString();
    $feesPage->toDate = $now->toDateString();

    $rows = $feesPage->getRowsProperty();
    expect($rows)->toHaveCount(1);
    expect($rows[0]['doctor_id'])->toBe($dentistOne->id);
    expect($rows[0]['gross_piasters'])->toBe(700000);
    expect($rows[0]['lab_deduction_piasters'])->toBe(200000);
    expect($rows[0]['net_piasters'])->toBe(500000);
    expect($rows[0]['due_piasters'])->toBe(225000);

    $summary = app(\App\Services\FinancialReportService::class)->summarize($now->toDateString(), $now->toDateString());
    expect($summary['doctors']['total_doctor_share_piasters'])->toBe(225000);
    expect($summary['doctors']['total_center_share_piasters'])->toBe(275000);
    expect($summary['partners']['prosthetic_paid_piasters'])->toBe(200000);
    expect($summary['net']['net_after_all_piasters'])->toBe(275000);

    // Cancelling the prosthetic company payment removes the transaction and restores balances
    $tx = \App\Models\DentalLabTransaction::query()
        ->where('dental_lab_id', $prostheticCompany->id)
        ->where('kind', \App\Enums\DentalLabTransactionKind::Payment->value)
        ->firstOrFail();

    Livewire::test(ExternalPaymentsPage::class)
        ->call('cancelTransaction', $tx->id);

    expect(\App\Models\DentalLabTransaction::query()->whereKey($tx->id)->exists())->toBeFalse();
    expect($prostheticCompany->fresh()->total_paid_piasters)->toBe(0);
});
