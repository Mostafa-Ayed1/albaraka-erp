<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ServiceType: string implements HasLabel, HasColor
{
    case Clinic = 'clinic';
    case Package = 'package';
    case Lab = 'lab';

    public function getLabel(): string
    {
        return match ($this) {
            self::Clinic => 'خدمة تخصص',
            self::Package => 'باقة',
            self::Lab => 'أشعة / تحليل',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Clinic => 'success',
            self::Package => 'primary',
            self::Lab => 'info',
        };
    }
}
