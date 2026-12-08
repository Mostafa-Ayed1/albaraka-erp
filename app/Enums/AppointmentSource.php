<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AppointmentSource: string implements HasLabel, HasColor
{
    case Website = 'website';
    case Walkin = 'walkin';

    public function getLabel(): string
    {
        return match ($this) {
            self::Website => 'الموقع',
            self::Walkin => 'حضور مباشر',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Website => 'info',
            self::Walkin => 'gray',
        };
    }
}
