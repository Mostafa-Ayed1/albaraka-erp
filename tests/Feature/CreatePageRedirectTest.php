<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Filament\Resources\Doctors\DoctorResource;
use App\Filament\Resources\Doctors\Pages\CreateDoctor;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Specialties\Pages\CreateSpecialty;
use App\Filament\Resources\Specialties\SpecialtyResource;
use App\Filament\Resources\Workstations\Pages\CreateWorkstation;
use App\Filament\Resources\Workstations\WorkstationResource;
use App\Models\Doctor;
use App\Models\Expense;
use App\Models\Specialty;
use App\Models\User;
use App\Models\Workstation;
use Livewire\Livewire;

test('saving a new record on create pages redirects back to create page for adding another', function (): void {
    $owner = User::factory()->create();
    $owner->assignRole('owner');
    $this->actingAs($owner);

    $spec = Specialty::query()->create([
        'name' => 'باطنة',
        'slug' => 'internal-' . uniqid(),
        'is_active' => true,
    ]);

    Livewire::test(CreateDoctor::class)
        ->fillForm([
            'specialty_id' => $spec->id,
            'name' => 'د. طارق محمود',
            'fee_piasters' => '300',
            'commission_percent' => 50,
            'is_available' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(DoctorResource::getUrl('create', ['record' => Doctor::query()->latest('id')->firstOrFail()]));

    Livewire::test(CreateSpecialty::class)
        ->fillForm([
            'name' => 'أنف وأذن',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(SpecialtyResource::getUrl('create', ['record' => Specialty::query()->latest('id')->firstOrFail()]));

    Livewire::test(CreateExpense::class)
        ->fillForm([
            'category' => ExpenseCategory::PettyCash->value,
            'title' => 'أدوات نظافة',
            'amount_piasters' => '150',
            'payment_method' => PaymentMethod::Cash->value,
            'expense_date' => now('Africa/Cairo')->toDateString(),
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(ExpenseResource::getUrl('create', ['record' => Expense::query()->latest('id')->firstOrFail()]));

    Livewire::test(CreateWorkstation::class)
        ->fillForm([
            'name' => 'جهاز ثالث',
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(WorkstationResource::getUrl('create', ['record' => Workstation::query()->latest('id')->firstOrFail()]));
});
