<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentKind: string implements HasLabel, HasColor
{
    case Payment = 'payment';
    case Refund = 'refund';

    public function getLabel(): string
    {
        return match ($this) {
            self::Payment => 'دفعة',
            self::Refund => 'استرداد',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Payment => 'success',
            self::Refund => 'danger',
        };
    }
}
