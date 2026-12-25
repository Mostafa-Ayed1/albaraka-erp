<?php

use App\Enums\AppointmentSource;
use App\Enums\DentalLabTransactionKind;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
use App\Enums\WorkShift;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Widgets\StatsOverview;
use App\Models\DentalLab;
use App\Models\Doctor;
use App\Models\Expense;
use App\Models\Specialty;
use App\Models\User;
use App\Models\Workstation;
use App\Services\BookingService;
use App\Services\DentalLabService;
use Carbon\Carbon;
use Livewire\Livewire;

test('dashboard shows collected, expenses, and external lab payments scoped by workstation and user shift', function (): void {
    $todayCairo = Carbon::today('Africa/Cairo');
    $todayStr = $todayCairo->toDateString();

    $owner = User::factory()->create();
    $owner->assignRole('owner');

    $ws1MorningUser = User::factory()->create(['work_shift' => WorkShift::Morning]);
    $ws1MorningUser->assignRole('reception');

    $ws1EveningUser = User::factory()->create(['work_shift' => WorkShift::Evening]);
    $ws1EveningUser->assignRole('reception');

    $ws2MorningUser = User::factory()->create(['work_shift' => WorkShift::Morning]);
    $ws2MorningUser->assignRole('reception');

    $internal = Specialty::query()->create(['name' => 'باطنة', 'slug' => 'int-' . uniqid(), 'is_active' => true]);
    $dental = Specialty::query()->create(['name' => 'أسنان', 'slug' => 'den-' . uniqid(), 'is_active' => true]);

    $internalDoc = Doctor::query()->create([
        'specialty_id' => $internal->id,
        'name' => 'د. باطنة',
        'slug' => 'd-int-' . uniqid(),
        'fee_piasters' => 20000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);
    $dentalDoc = Doctor::query()->create([
        'specialty_id' => $dental->id,
        'name' => 'د. أسنان',
        'slug' => 'd-den-' . uniqid(),
        'fee_piasters' => 30000,
        'commission_percent' => 50,
        'is_available' => true,
    ]);

    for ($d = 0; $d <= 6; $d++) {
        $internalDoc->schedules()->create(['weekday' => $d, 'start_time' => '08:00', 'end_time' => '23:00', 'slot_minutes' => 30]);
        $dentalDoc->schedules()->create(['weekday' => $d, 'start_time' => '08:00', 'end_time' => '23:00', 'slot_minutes' => 30]);
    }

    $ws1 = Workstation::query()->create([
        'name' => 'جهاز الدور الأول',
        'floor' => 'الدور الأول',
        'allow_lab' => true,
        'allow_emergency' => false,
        'is_active' => true,
    ]);
    $ws1->specialties()->sync([$internal->id]);
    $ws1->users()->sync([$ws1MorningUser->id, $ws1EveningUser->id]);

    $ws2 = Workstation::query()->create([
        'name' => 'جهاز الدور الثاني',
        'floor' => 'الدور الثاني',
        'allow_lab' => false,
        'allow_emergency' => false,
        'is_active' => true,
    ]);
    $ws2->specialties()->sync([$dental->id]);
    $ws2->users()->sync([$ws2MorningUser->id]);

    // Owner can edit work_shift from UserResource
    $this->actingAs($owner);
    Livewire::test(EditUser::class, ['record' => $ws1EveningUser->getKey()])
        ->fillForm(['work_shift' => WorkShift::Evening->value])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($ws1EveningUser->fresh()->work_shift)->toBe(WorkShift::Evening);

    $extLab = DentalLab::query()->create([
        'name' => 'معمل النخبة',
        'kind' => PartnerKind::ExternalLab,
        'is_active' => true,
    ]);

    // --- Morning Shift Events (10:00 Cairo) ---
    $this->travelTo($todayCairo->copy()->setTime(10, 0));

    // WS1 Morning: 200 EGP booking, 40 EGP expense, 100 EGP external lab payment
    app(BookingService::class)->createClinic(
        $internalDoc,
        $todayStr,
        null,
        'مريض صباح أول',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $ws1MorningUser,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'نثرية صباح أول',
        'amount_piasters' => 4000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $todayStr,
        'recorded_by' => $ws1MorningUser->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 10000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل صباح أول',
        by: $ws1MorningUser,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    // WS2 Morning: 300 EGP booking, 70 EGP expense, 150 EGP external lab payment
    app(BookingService::class)->createClinic(
        $dentalDoc,
        $todayStr,
        null,
        'مريض صباح ثاني',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Card, 'reference' => 'V-11'],
        $ws2MorningUser,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'نثرية صباح ثاني',
        'amount_piasters' => 7000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $todayStr,
        'recorded_by' => $ws2MorningUser->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 15000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل صباح ثاني',
        by: $ws2MorningUser,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    // --- Evening Shift Events (18:00 Cairo) ---
    $this->travelTo($todayCairo->copy()->setTime(18, 0));

    // WS1 Evening: 200 EGP booking, 60 EGP expense, 250 EGP external lab payment
    app(BookingService::class)->createClinic(
        $internalDoc,
        $todayStr,
        null,
        'مريض مسائي أول',
        '01033333333',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $ws1EveningUser,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'نثرية مسائي أول',
        'amount_piasters' => 6000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $todayStr,
        'recorded_by' => $ws1EveningUser->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 25000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل مسائي أول',
        by: $ws1EveningUser,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    // 1. WS1 Morning user sees ONLY WS1 Morning (200 collected, 40 expenses, 100 lab, 60 net) and Dashboard named الرئيسية
    $this->actingAs($ws1MorningUser);
    $this->get('/admin')
        ->assertOk()
        ->assertSee('الرئيسية')
        ->assertDontSee('لوحة التحكم');
    Livewire::test(StatsOverview::class)
        ->assertSee('المحصّل اليوم')
        ->assertSee('200 ج.م')
        ->assertSee('توتال المصروفات')
        ->assertSee('40 ج.م')
        ->assertSee('مدفوعات المعامل الخارجية')
        ->assertSee('100 ج.م')
        ->assertSee('صافي اليوم')
        ->assertSee('60 ج.م')
        ->assertSee('الشيفت الصباحي');

    // 2. WS1 Evening user sees ONLY WS1 Evening (200 collected, 60 expenses, 250 lab, -110 net)
    $this->actingAs($ws1EveningUser);
    Livewire::test(StatsOverview::class)
        ->assertSee('200 ج.م')
        ->assertSee('60 ج.م')
        ->assertSee('250 ج.م')
        ->assertSee('-110 ج.م')
        ->assertSee('الشيفت المسائي');

    // 3. WS2 Morning user sees ONLY WS2 Morning (300 collected, 70 expenses, 150 lab, 80 net)
    $this->actingAs($ws2MorningUser);
    Livewire::test(StatsOverview::class)
        ->assertSee('300 ج.م')
        ->assertSee('70 ج.م')
        ->assertSee('150 ج.م')
        ->assertSee('80 ج.م')
        ->assertSee('الشيفت الصباحي');

    // 4. Owner sees full-day totals across all workstations & shifts (700 collected, 170 expenses, 500 lab, 30 net)
    $this->actingAs($owner);
    Livewire::test(StatsOverview::class)
        ->assertSee('700 ج.م')
        ->assertSee('170 ج.م')
        ->assertSee('500 ج.م')
        ->assertSee('30 ج.م');
});
