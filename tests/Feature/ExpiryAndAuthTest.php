<?php

use App\Enums\AppointmentStatus;
use App\Filament\Pages\ActivityLogPage;
use App\Filament\Pages\ManageSettings;
use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\NewsPost;
use App\Models\Patient;
use App\Models\Specialty;
use App\Models\User;
use Spatie\Permission\Models\Role;

test('appointments:expire-pending cancels only expired unpaid pending appointments', function (): void {
    $expiredUnpaid = Appointment::query()->create([
        'booking_code' => 'BRK-100001',
        'type' => 'clinic',
        'source' => 'website',
        'status' => 'pending',
        'patient_name' => 'أول',
        'patient_phone' => '01012345678',
        'appointment_date' => now('Africa/Cairo')->addDay()->toDateString(),
        'slot_time' => '17:00',
        'subtotal_piasters' => 30000,
        'total_piasters' => 30000,
        'paid_piasters' => 0,
        'pending_expires_at' => now()->subMinute(),
    ]);

    $notExpired = Appointment::query()->create([
        'booking_code' => 'BRK-100002',
        'type' => 'clinic',
        'source' => 'website',
        'status' => 'pending',
        'patient_name' => 'ثاني',
        'patient_phone' => '01012345679',
        'appointment_date' => now('Africa/Cairo')->addDay()->toDateString(),
        'slot_time' => '17:30',
        'subtotal_piasters' => 30000,
        'total_piasters' => 30000,
        'paid_piasters' => 0,
        'pending_expires_at' => now()->addHours(6),
    ]);

    $this->artisan('appointments:expire-pending')->assertSuccessful();

    expect($expiredUnpaid->fresh()->status)->toBe(AppointmentStatus::Cancelled)
        ->and($expiredUnpaid->fresh()->cancel_reason)->toBe('expired')
        ->and($notExpired->fresh()->status)->toBe(AppointmentStatus::Pending);
});

test('reception cannot access settings, doctors, or activity log', function (): void {
    $reception = User::factory()->create();
    $reception->assignRole('reception');

    $this->actingAs($reception);

    expect(ManageSettings::canAccess())->toBeFalse()
        ->and(ActivityLogPage::canAccess())->toBeFalse()
        ->and($reception->can('viewAny', Doctor::class))->toBeFalse()
        ->and($reception->can('viewAny', Specialty::class))->toBeFalse()
        ->and($reception->can('viewAny', User::class))->toBeFalse()
        ->and($reception->can('viewAny', Appointment::class))->toBeTrue()
        ->and($reception->can('viewAny', Patient::class))->toBeTrue();

    $customRole = Role::findOrCreate('nurse_supervisor', 'web');
    $customUser = User::factory()->create();
    $customUser->assignRole($customRole);

    expect($customUser->can('viewAny', Patient::class))->toBeTrue();
});

test('public routes return 200', function (): void {
    $specialty = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'internal', 'is_active' => true]);
    $doctor = Doctor::query()->create([
        'specialty_id' => $specialty->id,
        'name' => 'د. أحمد',
        'slug' => 'dr-ahmed',
        'title' => 'استشاري',
        'fee_piasters' => 35000,
        'is_available' => true,
    ]);
    $post = NewsPost::query()->create([
        'category' => 'إعلان',
        'title' => 'خبر',
        'slug' => 'news-1',
        'body' => 'محتوى',
        'published_at' => now()->toDateString(),
        'is_published' => true,
    ]);

    $this->get('/')->assertOk();
    $this->get('/specialties/internal')->assertOk();
    $this->get('/doctors/dr-ahmed')->assertOk();
    $this->get('/news/news-1')->assertOk();
    $this->get('/privacy')->assertOk();
    $this->get('/sitemap.xml')->assertOk();
});
