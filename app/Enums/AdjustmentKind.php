<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum AdjustmentKind: string implements HasLabel, HasColor
{
    case Advance = 'advance';
    case Penalty = 'penalty';
    case Bonus = 'bonus';

    public function getLabel(): string
    {
        return match ($this) {
            self::Advance => 'سلفة',
            self::Penalty => 'جزاء',
            self::Bonus => 'مكافأة',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Advance => 'warning',
            self::Penalty => 'danger',
            self::Bonus => 'success',
        };
    }
}
