<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ExpenseCategory: string implements HasLabel, HasColor
{
    case Supplies = 'supplies';
    case Maintenance = 'maintenance';
    case Utilities = 'utilities';
    case Other = 'other';

    public function getLabel(): string
        {
        return match ($this) {
            self::Supplies => 'مستلزمات طبية',
            self::Maintenance => 'صيانة وتجهيزات',
            self::Utilities => 'كهرباء ومياه وإنترنت',
            self::Other => 'مصروفات أخرى',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Supplies => 'warning',
            self::Maintenance => 'info',
            self::Utilities => 'gray',
            self::Other => 'primary',
        };
    }
}
