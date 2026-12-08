<?php

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Appointment;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

function createSampleAppointment(int $totalPiasters = 35000): Appointment
{
    return Appointment::query()->create([
        'booking_code' => 'BRK-' . random_int(100000, 999999),
        'type' => 'clinic',
        'source' => 'website',
        'status' => 'confirmed',
        'patient_name' => 'خالد',
        'patient_phone' => '01012345678',
        'appointment_date' => now('Africa/Cairo')->addDay()->toDateString(),
        'slot_time' => '17:00',
        'subtotal_piasters' => $totalPiasters,
        'total_piasters' => $totalPiasters,
    ]);
}

test('partial then remaining payment updates paid_piasters and payment_status', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $appt = createSampleAppointment(35000);
    $service = app(PaymentService::class);

    $service->record($appt, PaymentKind::Payment, 10000, PaymentMethod::Cash, null, null, $owner);
    $appt->refresh();

    expect($appt->paid_piasters)->toBe(10000)
        ->and($appt->payment_status)->toBe(PaymentStatus::Partial);

    $service->record($appt, PaymentKind::Payment, 25000, PaymentMethod::Instapay, 'TXN-991', null, $owner);
    $appt->refresh();

    expect($appt->paid_piasters)->toBe(35000)
        ->and($appt->payment_status)->toBe(PaymentStatus::Paid)
        ->and($service->computePaidFromLedger($appt))->toBe(35000);
});

test('payment above remaining and non-cash without reference are rejected', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $appt = createSampleAppointment(35000);
    $service = app(PaymentService::class);

    expect(fn () => $service->record($appt, PaymentKind::Payment, 40000, PaymentMethod::Cash, null, null, $owner))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->record($appt, PaymentKind::Payment, 10000, PaymentMethod::Wallet, null, null, $owner))
        ->toThrow(ValidationException::class);
});

test('refund requires permission and cannot exceed paid amount', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
    $reception->assignRole('reception');

    $appt = createSampleAppointment(35000);
    $service = app(PaymentService::class);

    $service->record($appt, PaymentKind::Payment, 15000, PaymentMethod::Cash, null, null, $reception);

    expect(fn () => $service->record($appt, PaymentKind::Refund, 5000, PaymentMethod::Cash, null, null, $reception))
        ->toThrow(AuthorizationException::class);

    expect(fn () => $service->record($appt, PaymentKind::Refund, 20000, PaymentMethod::Cash, null, null, $owner))
        ->toThrow(ValidationException::class);

    $service->record($appt, PaymentKind::Refund, 5000, PaymentMethod::Cash, null, 'فرق', $owner);
    $appt->refresh();
    expect($appt->paid_piasters)->toBe(10000)
        ->and($appt->payment_status)->toBe(PaymentStatus::Partial);
});

test('payments are immutable and throw on update or delete', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $appt = createSampleAppointment(35000);
    $payment = app(PaymentService::class)->record($appt, PaymentKind::Payment, 10000, PaymentMethod::Cash, null, null, $owner);

    expect(fn () => $payment->update(['amount_piasters' => 5000]))->toThrow(\RuntimeException::class);
    expect(fn () => $payment->delete())->toThrow(\RuntimeException::class);
});
