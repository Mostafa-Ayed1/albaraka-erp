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

test('refund requires permission, cancellation path, and full paid amount', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $unauthorized = User::factory()->create();

    $appt = createSampleAppointment(35000);
    $service = app(PaymentService::class);

    $service->record($appt, PaymentKind::Payment, 15000, PaymentMethod::Cash, null, null, $reception);

    // User without payments.refund permission cannot refund
    expect(fn () => $service->record($appt, PaymentKind::Refund, 15000, PaymentMethod::Cash, null, null, $unauthorized, fromCancellation: true))
        ->toThrow(AuthorizationException::class);

    // Non-cancellation refund is rejected even by owner
    expect(fn () => $service->record($appt, PaymentKind::Refund, 15000, PaymentMethod::Cash, null, 'مباشر', $owner))
        ->toThrow(ValidationException::class);

    // Partial refund is rejected even from cancellation path
    expect(fn () => $service->record($appt, PaymentKind::Refund, 5000, PaymentMethod::Cash, null, 'جزئي', $owner, fromCancellation: true))
        ->toThrow(ValidationException::class);

    // Over-refund is rejected
    expect(fn () => $service->record($appt, PaymentKind::Refund, 20000, PaymentMethod::Cash, null, null, $owner, fromCancellation: true))
        ->toThrow(ValidationException::class);

    // Full refund via cancellation path succeeds for reception
    $service->record($appt, PaymentKind::Refund, 15000, PaymentMethod::Cash, null, 'إلغاء الحجز', $reception, fromCancellation: true);
    $appt->refresh();
    expect($appt->paid_piasters)->toBe(0)
        ->and($appt->payment_status)->toBe(PaymentStatus::Unpaid);
});

test('payments are immutable and throw on update or delete', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $appt = createSampleAppointment(35000);
    $payment = app(PaymentService::class)->record($appt, PaymentKind::Payment, 10000, PaymentMethod::Cash, null, null, $owner);

    expect(fn () => $payment->update(['amount_piasters' => 5000]))->toThrow(\RuntimeException::class);
    expect(fn () => $payment->delete())->toThrow(\RuntimeException::class);
});
