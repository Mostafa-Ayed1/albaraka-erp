<?php

use App\Models\Doctor;
use App\Models\Specialty;
use App\Services\SlotService;
use Carbon\Carbon;
use Database\Seeders\SyncDoctorsFromSheetSeeder;

test('SyncDoctorsFromSheetSeeder adds missing specialties without duplicating existing ones and replaces doctors with 24/7 schedules', function (): void {
    Specialty::query()->create(['name' => 'الباطنة والجهاز الهضمي', 'slug' => 'internal-medicine', 'is_active' => true]);
    Specialty::query()->create(['name' => 'طب الأطفال وحديثي الولادة', 'slug' => 'pediatrics', 'is_active' => true]);
    Specialty::query()->create(['name' => 'النساء والتوليد', 'slug' => 'obgyn', 'is_active' => true]);
    Specialty::query()->create(['name' => 'العظام والمفاصل', 'slug' => 'orthopedics', 'is_active' => true]);
    $dental = Specialty::query()->create(['name' => 'الأسنان وتجميل الأسنان', 'slug' => 'dentistry', 'default_commission_percent' => 50, 'is_active' => true]);
    Specialty::query()->create(['name' => 'الجلدية والتجميل', 'slug' => 'dermatology', 'is_active' => true]);
    Specialty::query()->create(['name' => 'الطوارئ', 'slug' => 'emergency', 'default_commission_percent' => 50, 'is_active' => true]);

    $oldDoctor = Doctor::query()->create([
        'specialty_id' => $dental->id,
        'name' => 'د. قديم تجريبي',
        'fee_piasters' => 25000,
        'is_available' => true,
    ]);

    $this->seed(SyncDoctorsFromSheetSeeder::class);

    // Old doctor removed
    expect(Doctor::withTrashed()->find($oldDoctor->id))->toBeNull();

    // 7 original specialties + 8 newly added from sheet (رمد، علاج طبيعي، أشعة، مخ وأعصاب، خدمات عامة، معمل، أنف وأذن وحنجرة، مسالك بولية) = 15
    expect(Specialty::query()->count())->toBe(15)
        ->and(Specialty::query()->where('name', 'رمد')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'علاج طبيعي')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'أشعة')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'مخ وأعصاب')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'خدمات عامة')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'معمل')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'أنف وأذن وحنجرة')->exists())->toBeTrue()
        ->and(Specialty::query()->where('name', 'مسالك بولية')->exists())->toBeTrue();

    // 47 real doctors imported (ID 36 with name '0' skipped)
    expect(Doctor::query()->count())->toBe(47)
        ->and(Doctor::query()->where('name', '0')->exists())->toBeFalse()
        ->and(Doctor::query()->where('name', 'حسين يوسف')->whereHas('specialty', fn ($q) => $q->where('slug', 'internal-medicine'))->exists())->toBeTrue()
        ->and(Doctor::query()->where('name', 'منذر الطائى')->whereHas('specialty', fn ($q) => $q->where('name', 'مسالك بولية'))->exists())->toBeTrue();

    // Every doctor is available 7 days / 24 hours and specialty commissions match rules (50% internal, 25% lab/radiology, 45% rest)
    expect(Specialty::query()->where('slug', 'internal-medicine')->value('default_commission_percent'))->toBe(50)
        ->and(Specialty::query()->where('name', 'معمل')->value('default_commission_percent'))->toBe(25)
        ->and(Specialty::query()->where('name', 'أشعة')->value('default_commission_percent'))->toBe(25)
        ->and(Specialty::query()->where('slug', 'dentistry')->value('default_commission_percent'))->toBe(45)
        ->and(Specialty::query()->where('slug', 'emergency')->value('default_commission_percent'))->toBe(45)
        ->and(Specialty::query()->where('slug', 'pediatrics')->value('default_commission_percent'))->toBe(45)
        ->and(Specialty::query()->where('name', 'رمد')->value('default_commission_percent'))->toBe(45)
        ->and(Specialty::query()->where('name', 'مسالك بولية')->value('default_commission_percent'))->toBe(45);

    $sampleDoc = Doctor::query()->where('name', 'منذر الطائى')->firstOrFail();
    expect($sampleDoc->effectiveCommissionPercent())->toBe(45);
    expect($sampleDoc->is_available)->toBeTrue()
        ->and($sampleDoc->schedules()->pluck('weekday')->all())->toBe([0, 1, 2, 3, 4, 5, 6])
        ->and($sampleDoc->schedules()->where('weekday', 0)->value('start_time'))->toBe('00:00')
        ->and($sampleDoc->schedules()->where('weekday', 0)->value('end_time'))->toBe('23:59');

    $slots = app(SlotService::class)->availableSlots($sampleDoc, Carbon::tomorrow('Africa/Cairo'));
    expect($slots->pluck('value'))->toContain('00:00', '12:00', '23:50');
});
