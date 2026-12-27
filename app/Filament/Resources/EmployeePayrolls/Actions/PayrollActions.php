<?php

namespace App\Filament\Resources\EmployeePayrolls\Actions;

use App\Enums\AdjustmentKind;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Models\EmployeePayroll;
use App\Services\PayrollService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class PayrollActions
{
    public static function addAdvance(): Action
    {
        return self::makeAdjustmentAction(
            name: 'add_advance',
            kind: AdjustmentKind::Advance,
            label: 'إضافة سلفة',
            color: 'warning',
            icon: 'heroicon-o-banknotes',
        );
    }

    public static function addPenalty(): Action
    {
        return self::makeAdjustmentAction(
            name: 'add_penalty',
            kind: AdjustmentKind::Penalty,
            label: 'إضافة جزاء',
            color: 'danger',
            icon: 'heroicon-o-exclamation-triangle',
        );
    }

    public static function addBonus(): Action
    {
        return self::makeAdjustmentAction(
            name: 'add_bonus',
            kind: AdjustmentKind::Bonus,
            label: 'إضافة مكافأة',
            color: 'success',
            icon: 'heroicon-o-gift',
        );
    }

    protected static function makeAdjustmentAction(
        string $name,
        AdjustmentKind $kind,
        string $label,
        string $color,
        string $icon,
    ): Action {
        return Action::make($name)
            ->label($label)
            ->color($color)
            ->icon($icon)
            ->visible(fn (EmployeePayroll $record): bool => $record->status === PayrollStatus::Draft
                && (auth()->user()?->can('payroll.manage') ?? false))
            ->modalHeading(fn (EmployeePayroll $record): string => "{$label} — {$record->employee->name} ({$record->month})")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('حفظ')
            ->modalCancelActionLabel('رجوع')
            ->schema(function (EmployeePayroll $record) use ($kind): array {
                $fields = [
                    Section::make('ملخص الشهر الحالي')
                        ->columns(2)
                        ->schema([
                            Placeholder::make('base')
                                ->label('الراتب الأساسي')
                                ->content(Money::format($record->base_salary_piasters)),
                            Placeholder::make('advances')
                                ->label('السلف المسجلة')
                                ->content(Money::format($record->advances_piasters)),
                            Placeholder::make('penalties')
                                ->label('الجزاءات المسجلة')
                                ->content(Money::format($record->penalties_piasters)),
                            Placeholder::make('net')
                                ->label('الصافي المتبقي حالياً')
                                ->content(fn (): HtmlString => new HtmlString(
                                    '<span class="font-bold text-primary">' . e(Money::format($record->net_salary_piasters)) . '</span>'
                                )),
                        ]),
                    TextInput::make('amount_egp')
                        ->label('المبلغ (ج.م)')
                        ->numeric()
                        ->minValue(0.01)
                        ->step('any')
                        ->suffix('ج.م')
                        ->placeholder('اكتب أو اختر...')
                        ->datalist(fn (): array => Money::egpDatalistOptions(allowZero: false))
                        ->required()
                        ->rules([
                            fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($kind, $record): void {
                                $piasters = Money::toPiasters($value);
                                if ($piasters <= 0) {
                                    $fail('يجب أن يكون المبلغ أكبر من صفر.');
                                } elseif ($kind === AdjustmentKind::Advance && $piasters > $record->net_salary_piasters) {
                                    $fail('مبلغ السلفة أكبر من المتبقي من راتب هذا الشهر.');
                                }
                            },
                        ]),
                    TextInput::make('reason')
                        ->label('السبب')
                        ->required()
                        ->maxLength(255),
                    DatePicker::make('occurred_on')
                        ->label('التاريخ')
                        ->default(now('Africa/Cairo')->toDateString())
                        ->required(),
                ];

                return $fields;
            })
            ->action(function (EmployeePayroll $record, array $data, Action $action) use ($kind, $label): void {
                try {
                    app(PayrollService::class)->recordAdjustment(
                        $record->employee,
                        $record->month,
                        $kind,
                        Money::toPiasters($data['amount_egp']),
                        $data['reason'],
                        $data['occurred_on'],
                        auth()->user(),
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'خطأ في البيانات')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title("تم تسجيل {$label} بنجاح")
                    ->success()
                    ->send();
            });
    }

    public static function settle(): Action
    {
        return Action::make('settle')
            ->label('صرف الراتب')
            ->color('primary')
            ->icon('heroicon-o-check-circle')
            ->visible(fn (EmployeePayroll $record): bool => $record->status === PayrollStatus::Draft
                && $record->net_salary_piasters >= 0
                && (auth()->user()?->can('payroll.settle') ?? false))
            ->modalHeading(fn (EmployeePayroll $record): string => "صرف راتب {$record->employee->name} ({$record->month})")
            ->modalWidth('lg')
            ->modalSubmitActionLabel('تأكيد الصرف')
            ->modalCancelActionLabel('رجوع')
            ->schema(fn (EmployeePayroll $record): array => [
                Section::make('تفاصيل الصافي')
                    ->columns(2)
                    ->schema([
                        Placeholder::make('base_salary')
                            ->label('الراتب الأساسي')
                            ->content(Money::format($record->base_salary_piasters)),
                        Placeholder::make('bonuses')
                            ->label('المكافآت (+)')
                            ->content(Money::format($record->bonuses_piasters)),
                        Placeholder::make('advances')
                            ->label('السلف (-)')
                            ->content(Money::format($record->advances_piasters)),
                        Placeholder::make('penalties')
                            ->label('الجزاءات (-)')
                            ->content(Money::format($record->penalties_piasters)),
                        Placeholder::make('net_salary')
                            ->label('الصافي المستحق للصرف')
                            ->content(fn (): HtmlString => new HtmlString(
                                '<span class="text-lg font-bold text-primary">' . e(Money::format($record->net_salary_piasters)) . '</span>'
                            ))
                            ->columnSpanFull(),
                    ]),
                Select::make('payment_method')
                    ->label('طريقة الصرف')
                    ->options(PaymentMethod::class)
                    ->default(PaymentMethod::Cash->value)
                    ->required()
                    ->live(),
                TextInput::make('payment_reference')
                    ->label('رقم العملية / المرجع')
                    ->visible(fn (Get $get): bool => filled($get('payment_method'))
                        && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                    ->required(fn (Get $get): bool => filled($get('payment_method'))
                        && (($get('payment_method') instanceof PaymentMethod ? $get('payment_method')->value : $get('payment_method')) !== PaymentMethod::Cash->value))
                    ->validationMessages([
                        'required' => 'اكتب رقم العملية.',
                    ]),
                TextInput::make('notes')
                    ->label('ملاحظة (اختياري)')
                    ->maxLength(255),
            ])
            ->action(function (EmployeePayroll $record, array $data, Action $action): void {
                $method = $data['payment_method'] instanceof PaymentMethod
                    ? $data['payment_method']
                    : PaymentMethod::from($data['payment_method']);

                try {
                    app(PayrollService::class)->settlePayroll(
                        $record,
                        $method,
                        $data['payment_reference'] ?? null,
                        $data['notes'] ?? null,
                        auth()->user(),
                    );
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title(collect($e->errors())->flatten()->first() ?? 'تعذر صرف الراتب')
                        ->danger()
                        ->send();
                    $action->halt();

                    return;
                }

                Notification::make()
                    ->title('تم صرف الراتب وإغلاق الشهر بنجاح')
                    ->success()
                    ->send();
            });
    }
}
