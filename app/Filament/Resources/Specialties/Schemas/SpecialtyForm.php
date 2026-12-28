<?php

namespace App\Filament\Resources\Specialties\Schemas;

use App\Models\Specialty;
use App\Support\Money;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class SpecialtyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('اسم التخصص')
                    ->required()
                    ->maxLength(120),
                TextInput::make('consultation_fee_piasters')
                    ->label('سعر الكشف أونلاين (ج.م)')
                    ->numeric()
                    ->nullable()
                    ->minValue(0)
                    ->step('any')
                    ->suffix('ج.م')
                    ->placeholder('اكتب أو اختر...')
                    ->datalist(fn (?Specialty $record): array => Money::egpDatalistOptions(
                        allowZero: true,
                        extraPiasters: $record?->consultation_fee_piasters,
                    ))
                    ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toEgpInput($state) : null)
                    ->dehydrateStateUsing(fn (mixed $state): ?int => ($state !== null && $state !== '') ? Money::toPiasters($state) : null)
                    ->helperText('يظهر في موقع الحجز الإلكتروني وعند مراجعة طلبات الأونلاين فقط، ولا يؤثر على أسعار الخدمات أو أتعاب الأطباء أو حجوزات الاستقبال داخل النظام.'),
                TextInput::make('fee_range_label')
                    ->label('نطاق سعر الكشف (اختياري)')
                    ->placeholder('مثال: 250 – 400 ج.م')
                    ->maxLength(80),
                TextInput::make('default_commission_percent')
                    ->label('نسبة الطبيب (%)')
                    ->numeric()
                    ->nullable()
                    ->minValue(0)
                    ->maxValue(100)
                    ->step('any')
                    ->suffix('%')
                    ->placeholder('0')
                    ->live()
                    ->disabled(fn (Get $get): bool => filled($get('fixed_doctor_fee_piasters')) && (float) $get('fixed_doctor_fee_piasters') > 0)
                    ->formatStateUsing(fn (mixed $state): ?string => $state !== null && $state !== '' ? Money::formatPercent((float) $state) : null)
                    ->dehydrateStateUsing(function (mixed $state, Get $get): ?float {
                        if (filled($get('fixed_doctor_fee_piasters')) && (float) $get('fixed_doctor_fee_piasters') > 0) {
                            return null;
                        }

                        return filled($state) ? round(max(0.0, min(100.0, (float) $state)), 2) : null;
                    })
                    ->helperText('تُحسب نسبة أطباء التخصص بناءً على هذه النسبة (تقبل الكسور مثل 47.5%) ما لم يُحدَّد مبلغ ثابت لكل حالة.'),
                TextInput::make('fixed_doctor_fee_piasters')
                    ->label('أو قيمة ثابتة لكل كشف / حالة (ج.م)')
                    ->numeric()
                    ->nullable()
                    ->minValue(0)
                    ->step(0.5)
                    ->suffix('ج.م')
                    ->placeholder('اتركه فارغاً لاستخدام النسبة %')
                    ->live()
                    ->afterStateUpdated(function (Set $set, mixed $state): void {
                        if (filled($state) && (float) $state > 0) {
                            $set('default_commission_percent', null);
                        }
                    })
                    ->formatStateUsing(fn (?int $state): ?string => ($state !== null && $state > 0) ? Money::toEgpInput($state) : null)
                    ->dehydrateStateUsing(fn (mixed $state): ?int => (filled($state) && (float) $state > 0) ? Money::toPiasters($state) : null)
                    ->helperText('مثال: 5 لتخصص التمريض — يحصل الممارس على هذا المبلغ الثابت عن كل حالة بدلاً من النسبة.'),
                Toggle::make('is_active')
                    ->label('مفعل')
                    ->default(true)
                    ->required(),
                Textarea::make('description')
                    ->label('الوصف')
                    ->rows(3)
                    ->columnSpanFull(),
            ]);
    }
}
