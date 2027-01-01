<?php

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Enums\SupplyCompanyTransactionKind;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Filament\Resources\SupplyCompanies\Pages\CreateSupplyCompany;
use App\Filament\Resources\SupplyCompanies\Pages\ListSupplyCompanies;
use App\Filament\Resources\SupplyCompanies\Pages\ViewSupplyCompany;
use App\Filament\Resources\SupplyCompanies\RelationManagers\TransactionsRelationManager;
use App\Filament\Resources\SupplyCompanies\SupplyCompanyResource;
use App\Models\Expense;
use App\Models\SupplyCompany;
use App\Models\SupplyCompanyTransaction;
use App\Models\User;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Livewire\Livewire;

test('supply companies track purchases, link payments from expenses, allow repeat purchases, and sync cancellations', function (): void {
    $today = Carbon::now('Africa/Cairo')->toDateString();

    $owner = User::factory()->create(['name' => 'صاحب المركز']);
    $owner->assignRole('owner');

    $reception = User::factory()->create(['name' => 'موظف استقبال']);
    $reception->assignRole('reception');

    // Reception cannot manage supply companies directly, but can pay them via Expenses
    $this->actingAs($reception);
    expect(SupplyCompanyResource::canViewAny())->toBeFalse()
        ->and($reception->can('supply_companies.pay'))->toBeTrue();

    // 1. Owner creates a supply company with an initial owed balance of 2,000 EGP
    $this->actingAs($owner);
    expect(SupplyCompanyResource::canViewAny())->toBeTrue();

    Livewire::test(CreateSupplyCompany::class)
        ->fillForm([
            'name' => 'شركة النور للمستلزمات الطبية',
            'phone' => '01012345678',
            'contact_person' => 'أحمد علي',
            'is_active' => true,
            'opening_amount_egp' => '2000',
            'opening_description' => 'فاتورة توريد سرنجات وجوانتيات',
            'opening_reference' => 'INV-101',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $company = SupplyCompany::query()->where('name', 'شركة النور للمستلزمات الطبية')->firstOrFail();
    expect($company->total_billed_piasters)->toBe(200000)
        ->and($company->total_paid_piasters)->toBe(0)
        ->and($company->balance_piasters)->toBe(200000)
        ->and($owner->can('delete', $company))->toBeFalse();

    // 2. Reception pays 800 EGP from Expenses -> automatically deducts from company balance
    $this->actingAs($reception);
    Livewire::test(CreateExpense::class)
        ->fillForm([
            'category' => ExpenseCategory::Supplies->value,
            'supply_company_id' => $company->id,
            'title' => 'دفعة من المستلزمات',
            'amount_piasters' => '800',
            'expense_date' => $today,
            'payment_method' => PaymentMethod::Cash->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $company->refresh();
    expect($company->total_billed_piasters)->toBe(200000)
        ->and($company->total_paid_piasters)->toBe(80000)
        ->and($company->balance_piasters)->toBe(120000);

    $expense1 = Expense::query()->where('supply_company_id', $company->id)->firstOrFail();
    expect($expense1->category)->toBe(ExpenseCategory::Supplies)
        ->and($expense1->supply_company_transaction_id)->not->toBeNull()
        ->and($reception->can('update', $expense1))->toBeFalse();

    // 3. Owner buys again -> adds another 500 EGP invoice to the company's account
    $this->actingAs($owner);
    Livewire::test(ListSupplyCompanies::class)
        ->assertOk()
        ->callTableAction('add_charge', $company, [
            'amount_egp' => '500',
            'description' => 'فاتورة شاش وقطن ومحاليل',
            'reference' => 'INV-202',
            'occurred_on' => $today,
        ])
        ->assertHasNoTableActionErrors();

    $company->refresh();
    expect($company->total_billed_piasters)->toBe(250000)
        ->and($company->total_paid_piasters)->toBe(80000)
        ->and($company->balance_piasters)->toBe(170000);

    // 4. Owner pays 700 EGP directly from SupplyCompany View -> creates linked Expense too
    Livewire::test(ViewSupplyCompany::class, ['record' => $company->getKey()])
        ->assertOk()
        ->callAction('pay_company', [
            'amount_egp' => '700',
            'payment_method' => PaymentMethod::Instapay->value,
            'reference' => 'IP-9988',
            'occurred_on' => $today,
            'description' => 'دفعة ثانية انستاباي',
        ])
        ->assertHasNoActionErrors();

    $company->refresh();
    expect($company->total_billed_piasters)->toBe(250000)
        ->and($company->total_paid_piasters)->toBe(150000)
        ->and($company->balance_piasters)->toBe(100000)
        ->and(Expense::query()->where('supply_company_id', $company->id)->count())->toBe(2);

    // Financial Report counts the 1,500 EGP payments ONCE in supplies/total_expenses & lists company balance
    $report = app(FinancialReportService::class)->summarize($today, $today);
    expect($report['expenses']['supplies_piasters'])->toBe(150000)
        ->and($report['expenses']['total_expenses_piasters'])->toBe(150000)
        ->and($report['net']['total_outflows_piasters'])->toBe(150000)
        ->and($report['supply_companies']['list'])->toHaveCount(1)
        ->and($report['supply_companies']['list'][0]['balance_piasters'])->toBe(100000);

    // 5. Cancelling expense1 in ListExpenses reverses its payment in SupplyCompany
    Livewire::test(ListExpenses::class)
        ->callTableAction('delete', $expense1)
        ->assertHasNoTableActionErrors();

    $company->refresh();
    expect($expense1->fresh()->trashed())->toBeTrue()
        ->and($company->total_paid_piasters)->toBe(70000)
        ->and($company->balance_piasters)->toBe(180000);

    // 6. Cancelling the remaining payment in TransactionsRelationManager deletes its Expense too
    $tx2 = SupplyCompanyTransaction::query()
        ->where('supply_company_id', $company->id)
        ->where('kind', SupplyCompanyTransactionKind::Payment->value)
        ->firstOrFail();

    Livewire::test(TransactionsRelationManager::class, [
        'ownerRecord' => $company,
        'pageClass' => ViewSupplyCompany::class,
    ])
        ->callTableAction('cancel_transaction', $tx2)
        ->assertHasNoTableActionErrors();

    $company->refresh();
    expect($company->total_paid_piasters)->toBe(0)
        ->and($company->balance_piasters)->toBe(250000)
        ->and(Expense::query()->where('supply_company_id', $company->id)->count())->toBe(0);

    // 7. app:clear-transactions zeroes company balances and removes transactions while keeping company
    $this->artisan('app:clear-transactions --force')->assertSuccessful();
    $company->refresh();
    expect($company->total_billed_piasters)->toBe(0)
        ->and($company->total_paid_piasters)->toBe(0)
        ->and($company->balance_piasters)->toBe(0)
        ->and(SupplyCompanyTransaction::query()->count())->toBe(0)
        ->and($owner->can('delete', $company))->toBeTrue();
});
