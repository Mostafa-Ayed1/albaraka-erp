<?php

namespace App\Filament\Resources\Specialties\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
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
                    ->suffix('%')
                    ->placeholder('0')
                    ->helperText('تُحسب نسبة كل أطباء هذا التخصص بناءً على هذه النسبة (مثلاً: 50 لعيادات الأسنان والطوارئ).'),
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
