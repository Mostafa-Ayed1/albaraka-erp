<?php

namespace App\Filament\Resources\Specialties\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class SpecialtyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('اسم التخصص')
                    ->required()
                    ->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, ?string $state, ?string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')
                    ->label('الرابط (Slug) — اختياري')
                    ->placeholder('يُنشأ تلقائياً إذا تُرك فارغاً')
                    ->nullable()
                    ->unique(ignoreRecord: true)
                    ->maxLength(120),
                TextInput::make('icon')
                    ->label('أيقونة Material Symbols')
                    ->required()
                    ->default('stethoscope')
                    ->helperText('مثال: stethoscope, dentistry, child_care, orthopedics'),
                TextInput::make('fee_range_label')
                    ->label('نطاق سعر الكشف (اختياري)')
                    ->placeholder('مثال: 250 – 400 ج.م')
                    ->maxLength(80),
                TextInput::make('default_commission_percent')
                    ->label('نسبة الطبيب الافتراضية (%) — اختياري')
                    ->numeric()
                    ->nullable()
                    ->minValue(0)
                    ->maxValue(100)
                    ->suffix('%')
                    ->helperText('مثال: 50 لتخصص الأسنان (50% للطبيب و 50% للمركز بعد خصم التركيبة)'),
                TextInput::make('sort_order')
                    ->label('الترتيب')
                    ->required()
                    ->numeric()
                    ->default(0),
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
