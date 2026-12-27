<?php

namespace App\Filament\Resources\DentalLabs\Actions;

use App\Enums\PaymentMethod;
use App\Models\DentalLab;
use App\Services\DentalLabService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class DentalLabActions
{
    public static function pay(): Action
    {
        return Action::make('pay_lab')
            ->label('تسجيل دفعة للشركة')
            ->color('success')
            ->icon('heroicon-o-banknotes')
            ->visible(fn (DentalLab $record): bool => $record->balance_piasters > 0
                && (auth()->user()?->can('dental_labs.pay') ?? false))
            ->modalHeading(fn (DentalLab $record): string => "سداد حساب — {$record->name}")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('تأكيد السداد')
            ->modalCancelActionLabel('رجوع')
            ->schema(fn (DentalLab $record): array => [
                Section::make('ملخص الحساب التراكمي')
                    ->columns(3)
                    ->schema([
                        Placeholder::make('total_billed')
                            ->label('إجمالي التركيبات')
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
                    ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: false, extraPiasters: $record->balance_piasters))
                    ->required()
                    ->default(Money::toEgpInput($record->balance_piasters))
                    ->rules([
                        fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                            $piasters = Money::toPiasters($value);
                            if ($piasters <= 0) {
                                $fail('يجب أن يكون المبلغ أكبر من صفر.');
                            } elseif ($piasters > $record->balance_piasters) {
                                $fail('المبلغ أكبر من الرصيد المتبقي للشركة.');
                            }
                        },
                    ]),
                Select::make('payment_method')
                    ->label('طريقة الدفع')
                    ->options(PaymentMethod::class)
                    ->default(PaymentMethod::Cash->value)
                    ->required()
                    ->live(),
                TextInput::make('reference')
                    ->label('رقم العملية / المرجع')
                    ->visible(fn (Get $get): bool => filled($get('payment_method'))
                        && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                    ->required(fn (Get $get): bool => filled($get('payment_method'))
                        && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                    ->validationMessages([
                        'required' => 'اكتب رقم العملية.',
                    ]),
                TextInput::make('description')
                    ->label('بيان / ملاحظة (اختياري)')
                    ->placeholder('دفعة تحت الحساب')
                    ->maxLength(255),
            ])
            ->action(function (DentalLab $record, array $data, Action $action): void {
                $method = $data['payment_method'] instanceof PaymentMethod
                    ? $data['payment_method']
                    : PaymentMethod::from($data['payment_method']);

                try {
                    app(DentalLabService::class)->recordLabPayment(
                        $record,
                        Money::toPiasters($data['amount_egp']),
                        $method,
                        $data['reference'] ?? null,
                        $data['description'] ?? null,
                        auth()->user(),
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
                    ->title('تم تسجيل الدفعة وتحديث الرصيد التراكمي')
                    ->success()
                    ->send();
            });
    }
}
