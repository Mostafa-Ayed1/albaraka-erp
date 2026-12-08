<?php

use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Appointments\Pages\ListAppointments;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\Specialty;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Livewire\Livewire;

function makePendingBooking(int $feePiasters = 35000): Appointment
{
    $specialty = Specialty::query()->create(['name' => 'باطنة', 'slug' => 's-' . uniqid(), 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. أحمد',
        'slug' => 'd-' . uniqid(),
        'title' => 'استشاري',
        'fee_piasters' => $feePiasters,
        'is_available' => true,
    ]);
    for ($d = 0; $d <= 6; $d++) {
        $doctor->schedules()->create(['weekday' => $d, 'start_time' => '17:00', 'end_time' => '21:00', 'slot_minutes' => 30]);
    }

    return app(BookingService::class)->createClinic(
        $doctor,
        Carbon::now('Africa/Cairo')->addDay()->toDateString(),
        '17:00',
        'محمود حسن',
        '01012345678',
        AppointmentSource::Website,
    );
}

test('confirmation dialog with unpaid choice confirms without payment row', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $this->actingAs($reception);

    $appt = makePendingBooking(35000);

    Livewire::test(ListAppointments::class)
        ->callTableAction('confirm', $appt, data: [
            'payment_choice' => 'unpaid',
            'open_whatsapp' => false,
        ])
        ->assertHasNoTableActionErrors();

    $appt->refresh();
    expect($appt->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appt->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($appt->paid_piasters)->toBe(0)
        ->and($appt->payments)->toHaveCount(0);
});

test('confirmation dialog with partial payment creates one payment row and sets partial', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $this->actingAs($reception);

    $appt = makePendingBooking(35000);

    Livewire::test(ListAppointments::class)
        ->callTableAction('confirm', $appt, data: [
            'payment_choice' => 'partial',
            'amount_egp' => 100,
            'method' => PaymentMethod::Cash->value,
            'open_whatsapp' => false,
        ])
        ->assertHasNoTableActionErrors();

    $appt->refresh();
    expect($appt->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appt->payment_status)->toBe(PaymentStatus::Partial)
        ->and($appt->paid_piasters)->toBe(10000)
        ->and($appt->remaining_piasters)->toBe(25000)
        ->and($appt->payments)->toHaveCount(1);
});

test('confirmation dialog with full payment marks appointment paid', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $this->actingAs($reception);

    $appt = makePendingBooking(35000);

    Livewire::test(ListAppointments::class)
        ->callTableAction('confirm', $appt, data: [
            'payment_choice' => 'full',
            'method' => PaymentMethod::Card->value,
            'reference' => 'VISA-881',
            'open_whatsapp' => false,
        ])
        ->assertHasNoTableActionErrors();

    $appt->refresh();
    expect($appt->status)->toBe(AppointmentStatus::Confirmed)
        ->and($appt->payment_status)->toBe(PaymentStatus::Paid)
        ->and($appt->paid_piasters)->toBe(35000)
        ->and($appt->remaining_piasters)->toBe(0);
});

test('confirmation dialog rejects partial amount >= remaining, zero, and wallet without reference', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $this->actingAs($reception);

    $appt = makePendingBooking(35000);

    Livewire::test(ListAppointments::class)
        ->callTableAction('confirm', $appt, data: [
            'payment_choice' => 'partial',
            'amount_egp' => 350,
            'method' => PaymentMethod::Cash->value,
        ])
        ->assertHasTableActionErrors(['amount_egp']);

    Livewire::test(ListAppointments::class)
        ->callTableAction('confirm', $appt, data: [
            'payment_choice' => 'partial',
            'amount_egp' => 0,
            'method' => PaymentMethod::Cash->value,
        ])
        ->assertHasTableActionErrors(['amount_egp']);

    Livewire::test(ListAppointments::class)
        ->callTableAction('confirm', $appt, data: [
            'payment_choice' => 'partial',
            'amount_egp' => 100,
            'method' => PaymentMethod::Wallet->value,
            'reference' => '',
        ])
        ->assertHasTableActionErrors(['reference']);
});

test('confirming an already confirmed appointment changes nothing', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $appt = makePendingBooking(35000);
    app(BookingService::class)->confirmAppointment($appt, 'unpaid', null, null, null, null, $owner);

    $second = app(BookingService::class)->confirmAppointment($appt, 'full', 35000, PaymentMethod::Cash, null, null, $owner);
    expect($second)->toBeNull();
    expect($appt->fresh()->payments)->toHaveCount(0);
});

test('reception cannot cancel paid booking while owner can with refund row', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $appt = makePendingBooking(35000);
    app(BookingService::class)->confirmAppointment($appt, 'partial', 10000, PaymentMethod::Cash, null, null, $reception);

    $this->actingAs($reception);
    Livewire::test(ListAppointments::class)
        ->assertTableActionHidden('cancel', $appt);

    $this->actingAs($owner);
    Livewire::test(ListAppointments::class)
        ->callTableAction('cancel', $appt, data: [
            'reason_preset' => 'اعتذار المريض',
            'refund_amount_egp' => 100,
            'refund_method' => PaymentMethod::Cash->value,
        ])
        ->assertHasNoTableActionErrors();

    $appt->refresh();
    expect($appt->status)->toBe(AppointmentStatus::Cancelled)
        ->and($appt->paid_piasters)->toBe(0)
        ->and($appt->payments)->toHaveCount(2);
});

test('mark visited with remaining balance requires payment or owner override with reason', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');
    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $appt = makePendingBooking(35000);
    app(BookingService::class)->confirmAppointment($appt, 'unpaid', null, null, null, null, $reception);

    // Reception cannot allow unpaid visit
    expect(fn () => app(BookingService::class)->markVisited($appt, false, null, null, null, 'موافقة', $reception))
        ->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);

    // Owner can allow unpaid visit with reason
    $visited = app(BookingService::class)->markVisited($appt, false, null, null, null, 'موافقة الإدارة', $owner);
    expect($visited->status)->toBe(AppointmentStatus::Visited)
        ->and($visited->unpaid_visit_reason)->toBe('موافقة الإدارة');
});
