<?php

use App\Enums\AppointmentSource;
use App\Enums\ExpenseCategory;
use App\Enums\PartnerKind;
use App\Enums\PaymentMethod;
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

test('dashboard shows collected, expenses, and external lab payments scoped individually per user account and removes shifts', function (): void {
    $todayCairo = Carbon::today('Africa/Cairo');
    $todayStr = $todayCairo->toDateString();

    $owner = User::factory()->create(['name' => 'الإدارة']);
    $owner->assignRole('owner');

    $ws1AccountA = User::factory()->create(['name' => 'استقبال 1 - صباح']);
    $ws1AccountA->assignRole('reception');

    $ws1AccountB = User::factory()->create(['name' => 'استقبال 1 - مساء']);
    $ws1AccountB->assignRole('reception');

    $ws2Account = User::factory()->create(['name' => 'استقبال 2']);
    $ws2Account->assignRole('reception');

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
    $ws1->users()->sync([$ws1AccountA->id, $ws1AccountB->id]);

    $ws2 = Workstation::query()->create([
        'name' => 'جهاز الدور الثاني',
        'floor' => 'الدور الثاني',
        'allow_lab' => false,
        'allow_emergency' => false,
        'is_active' => true,
    ]);
    $ws2->specialties()->sync([$dental->id]);
    $ws2->users()->sync([$ws2Account->id]);

    // UserResource no longer renders work_shift field
    $this->actingAs($owner);
    Livewire::test(EditUser::class, ['record' => $ws1AccountB->getKey()])
        ->assertOk()
        ->assertDontSee('الشيفت المسؤول عنه');

    $extLab = DentalLab::query()->create([
        'name' => 'معمل النخبة',
        'kind' => PartnerKind::ExternalLab,
        'is_active' => true,
    ]);

    $this->travelTo($todayCairo->copy()->setTime(10, 0));

    // Account A on WS1: 200 EGP booking, 40 EGP expense, 100 EGP external lab payment
    app(BookingService::class)->createClinic(
        $internalDoc,
        $todayStr,
        null,
        'مريض حساب أ',
        '01011111111',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $ws1AccountA,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'نثرية حساب أ',
        'amount_piasters' => 4000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $todayStr,
        'recorded_by' => $ws1AccountA->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 10000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل حساب أ',
        by: $ws1AccountA,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    // Account B on the SAME WS1 and SAME hour (no shift logic): 200 EGP booking, 60 EGP expense, 250 EGP external lab payment
    app(BookingService::class)->createClinic(
        $internalDoc,
        $todayStr,
        null,
        'مريض حساب ب',
        '01033333333',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Cash],
        $ws1AccountB,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'نثرية حساب ب',
        'amount_piasters' => 6000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $todayStr,
        'recorded_by' => $ws1AccountB->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 25000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل حساب ب',
        by: $ws1AccountB,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    // Account C on WS2: 300 EGP booking, 70 EGP expense, 150 EGP external lab payment
    app(BookingService::class)->createClinic(
        $dentalDoc,
        $todayStr,
        null,
        'مريض حساب ج',
        '01022222222',
        AppointmentSource::Walkin,
        null,
        ['choice' => 'full', 'method' => PaymentMethod::Card, 'reference' => 'V-11'],
        $ws2Account,
    );
    Expense::query()->create([
        'category' => ExpenseCategory::PettyCash->value,
        'title' => 'نثرية حساب ج',
        'amount_piasters' => 7000,
        'payment_method' => PaymentMethod::Cash->value,
        'expense_date' => $todayStr,
        'recorded_by' => $ws2Account->id,
    ]);
    app(DentalLabService::class)->recordLabPayment(
        lab: $extLab,
        amountPiasters: 15000,
        method: PaymentMethod::Cash,
        reference: null,
        description: 'دفعة معمل حساب ج',
        by: $ws2Account,
        occurredAt: Carbon::now('Africa/Cairo'),
        allowAdvance: true,
    );

    // 1. Account A sees ONLY Account A (200 collected, 40 expenses, 100 lab, 60 net) and Dashboard named الرئيسية
    $this->actingAs($ws1AccountA);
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
        ->assertSee('حساب: استقبال 1 - صباح')
        ->assertDontSee('الشيفت');

    // 2. Account B on the SAME WS1 sees ONLY Account B (200 collected, 60 expenses, 250 lab, -110 net)
    $this->actingAs($ws1AccountB);
    Livewire::test(StatsOverview::class)
        ->assertSee('200 ج.م')
        ->assertSee('60 ج.م')
        ->assertSee('250 ج.م')
        ->assertSee('-110 ج.م')
        ->assertSee('حساب: استقبال 1 - مساء');

    // 3. Account C on WS2 sees ONLY Account C (300 collected, 70 expenses, 150 lab, 80 net)
    $this->actingAs($ws2Account);
    Livewire::test(StatsOverview::class)
        ->assertSee('300 ج.م')
        ->assertSee('70 ج.م')
        ->assertSee('150 ج.م')
        ->assertSee('80 ج.م')
        ->assertSee('حساب: استقبال 2');

    // 4. Owner sees full-day totals across all accounts (700 collected, 170 expenses, 500 lab, 30 net)
    $this->actingAs($owner);
    Livewire::test(StatsOverview::class)
        ->assertSee('700 ج.م')
        ->assertSee('170 ج.م')
        ->assertSee('500 ج.م')
        ->assertSee('30 ج.م');
});
