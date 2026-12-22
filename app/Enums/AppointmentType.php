<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AppointmentType: string implements HasLabel, HasColor
{
    case Clinic = 'clinic';
    case Emergency = 'emergency';
    case Prosthetic = 'prosthetic';
    case Lab = 'lab';
    case Home = 'home';

    public function getLabel(): string
    {
        return match ($this) {
            self::Clinic => 'عيادة',
            self::Emergency => 'طوارئ',
            self::Prosthetic => 'تركيبة أسنان',
            self::Lab => 'أشعة وتحاليل',
            self::Home => 'سحب منزلي',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Clinic => 'primary',
            self::Emergency => 'danger',
            self::Prosthetic => 'warning',
            self::Lab => 'info',
            self::Home => 'gray',
        };
    }
}
