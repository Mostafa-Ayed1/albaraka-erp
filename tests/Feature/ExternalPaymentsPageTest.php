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

    expect($externalLab->fresh()->total_paid_piasters)->toBe(41000);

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
