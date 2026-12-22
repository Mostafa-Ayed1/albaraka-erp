<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ItemType: string implements HasLabel, HasColor
{
    case Consultation = 'consultation';
    case Emergency = 'emergency';
    case Prosthetic = 'prosthetic';
    case Package = 'package';
    case Lab = 'lab';

    public function getLabel(): string
    {
        return match ($this) {
            self::Consultation => 'كشف',
            self::Emergency => 'طوارئ',
            self::Prosthetic => 'تركيبة أسنان',
            self::Package => 'باقة',
            self::Lab => 'أشعة / تحليل',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Consultation => 'primary',
            self::Emergency => 'danger',
            self::Prosthetic => 'warning',
            self::Package => 'info',
            self::Lab => 'gray',
        };
    }
}
