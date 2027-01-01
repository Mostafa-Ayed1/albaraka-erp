<?php

namespace App\Filament\Resources\SupplyCompanies\Actions;

use App\Enums\PaymentMethod;
use App\Models\SupplyCompany;
use App\Services\SupplyCompanyService;
use App\Support\Money;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class SupplyCompanyActions
{
    public static function addCharge(): Action
    {
        return Action::make('add_charge')
            ->label('إضافة فاتورة / مستحق')
            ->color('warning')
            ->icon(Heroicon::OutlinedPlusCircle)
            ->visible(fn (): bool => (auth()->user()?->can('supply_companies.manage') ?? false)
                || (auth()->user()?->hasRole('owner') ?? false))
            ->modalHeading(fn (SupplyCompany $record): string => "إضافة فاتورة مشتريات — {$record->name}")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('إضافة للحساب')
            ->modalCancelActionLabel('رجوع')
            ->schema(fn (SupplyCompany $record): array => [
                Section::make('ملخص الحساب الحالي')
                    ->columns(3)
                    ->schema([
                        Placeholder::make('total_billed')
                            ->label('إجمالي الفواتير')
                            ->content(Money::format($record->total_billed_piasters)),
                        Placeholder::make('total_paid')
                            ->label('المدفوع')
                            ->content(Money::format($record->total_paid_piasters)),
                        Placeholder::make('balance')
                            ->label('المتبقي للشركة')
                            ->content(fn (): HtmlString => new HtmlString(
                                '<span class="font-bold text-danger">' . e(Money::format($record->balance_piasters)) . '</span>'
                            )),
                    ]),
                TextInput::make('amount_egp')
                    ->label('قيمة الفاتورة / المبلغ المستحق (ج.م)')
                    ->numeric()
                    ->minValue(0.01)
                    ->step('any')
                    ->suffix('ج.م')
                    ->placeholder('اكتب أو اختر...')
                    ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: false))
                    ->required(),
                TextInput::make('description')
                    ->label('بيان المشتريات')
                    ->placeholder('مثال: سرنجات وجوانتيات ومستلزمات طبية')
                    ->required()
                    ->maxLength(255),
                TextInput::make('reference')
                    ->label('رقم الفاتورة (اختياري)')
                    ->maxLength(100),
                DatePicker::make('occurred_on')
                    ->label('تاريخ الفاتورة')
                    ->default(now('Africa/Cairo')->toDateString())
                    ->required(),
            ])
            ->action(function (SupplyCompany $record, array $data, Action $action): void {
                $nowCairo = Carbon::now('Africa/Cairo');
                $dateStr = Carbon::parse($data['occurred_on'], 'Africa/Cairo')->toDateString();
                $occurredAt = $dateStr === $nowCairo->toDateString()
                    ? $nowCairo
                    : Carbon::parse($dateStr, 'Africa/Cairo')->setTime(12, 0);

                try {
                    app(SupplyCompanyService::class)->recordCharge(
                        company: $record,
                        amountPiasters: Money::toPiasters($data['amount_egp']),
                        description: $data['description'],
                        by: auth()->user(),
                        reference: $data['reference'] ?? null,
                        occurredAt: $occurredAt,
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'تعذر إضافة الفاتورة')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تمت إضافة الفاتورة على حساب الشركة بنجاح')
                    ->success()
                    ->send();
            });
    }

    public static function pay(): Action
    {
        return Action::make('pay_company')
            ->label('تسجيل دفعة سداد')
            ->color('success')
            ->icon(Heroicon::OutlinedBanknotes)
            ->visible(fn (): bool => (auth()->user()?->can('supply_companies.pay') ?? false)
                || (auth()->user()?->can('supply_companies.manage') ?? false)
                || (auth()->user()?->hasRole('owner') ?? false))
            ->modalHeading(fn (SupplyCompany $record): string => "سداد حساب — {$record->name}")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('تأكيد السداد')
            ->modalCancelActionLabel('رجوع')
            ->schema(fn (SupplyCompany $record): array => [
                Section::make('ملخص الحساب التراكمي')
                    ->columns(3)
                    ->schema([
                        Placeholder::make('total_billed')
                            ->label('إجمالي الفواتير')
                            ->content(Money::format($record->total_billed_piasters)),
                        Placeholder::make('total_paid')
                            ->label('المدفوع')
                            ->content(Money::format($record->total_paid_piasters)),
                        Placeholder::make('balance')
                            ->label('المتبقي للشركة')
                            ->content(fn (): HtmlString => new HtmlString(
                                '<span class="font-bold text-danger">' . e(Money::format($record->balance_piasters)) . '</span>'
                            )),
                    ]),
                TextInput::make('amount_egp')
                    ->label('المبلغ المدفوع الآن (ج.م)')
                    ->numeric()
                    ->minValue(0.01)
                    ->step('any')
                    ->suffix('ج.م')
                    ->placeholder('اكتب أو اختر...')
                    ->datalist(fn (): array => Money::egpDatalistOptions(
                        allowZero: false,
                        extraPiasters: $record->balance_piasters > 0 ? $record->balance_piasters : null
                    ))
                    ->required()
                    ->default($record->balance_piasters > 0 ? Money::toEgpInput($record->balance_piasters) : null),
                Select::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options(PaymentMethod::class)
                    ->default(PaymentMethod::Cash->value)
                    ->required()
                    ->live(),
                TextInput::make('reference')
                    ->label('رقم العملية / الإيصال')
                    ->visible(fn (Get $get): bool => filled($get('payment_method'))
                        && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                    ->required(fn (Get $get): bool => filled($get('payment_method'))
                        && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                    ->validationMessages([
                        'required' => 'اكتب رقم العملية.',
                    ]),
                DatePicker::make('occurred_on')
                    ->label('تاريخ السداد')
                    ->default(now('Africa/Cairo')->toDateString())
                    ->required(),
                TextInput::make('description')
                    ->label('بيان / ملاحظة (اختياري)')
                    ->placeholder('دفعة تحت الحساب')
                    ->maxLength(255),
            ])
            ->action(function (SupplyCompany $record, array $data, Action $action): void {
                $method = $data['payment_method'] instanceof PaymentMethod
                    ? $data['payment_method']
                    : PaymentMethod::from($data['payment_method']);

                $nowCairo = Carbon::now('Africa/Cairo');
                $dateStr = Carbon::parse($data['occurred_on'], 'Africa/Cairo')->toDateString();
                $occurredAt = $dateStr === $nowCairo->toDateString()
                    ? $nowCairo
                    : Carbon::parse($dateStr, 'Africa/Cairo')->setTime(12, 0);

                try {
                    app(SupplyCompanyService::class)->recordPayment(
                        company: $record,
                        amountPiasters: Money::toPiasters($data['amount_egp']),
                        method: $method,
                        reference: $data['reference'] ?? null,
                        description: $data['description'] ?? null,
                        by: auth()->user(),
                        occurredAt: $occurredAt,
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'تعذر تسجيل الدفعة')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم تسجيل الدفعة في المصروفات وتحديث رصيد الشركة')
                    ->success()
                    ->send();
            });
    }
}
