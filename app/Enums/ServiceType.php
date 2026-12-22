<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ServiceType: string implements HasLabel, HasColor
{
    case Package = 'package';
    case Lab = 'lab';

    public function getLabel(): string
    {
        return match ($this) {
            self::Package => 'باقة',
            self::Lab => 'أشعة / تحليل',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Package => 'primary',
            self::Lab => 'info',
        };
    }
}
