<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PaymentMethod: string implements HasLabel, HasColor
{
    case Cash = 'cash';
    case Card = 'card';
    case Wallet = 'wallet';
    case Instapay = 'instapay';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'نقدي',
            self::Card => 'فيزا',
            self::Wallet => 'محفظة (فودافون كاش…)',
            self::Instapay => 'إنستاباي',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Cash => 'success',
            self::Card => 'info',
            self::Wallet => 'warning',
            self::Instapay => 'primary',
        };
    }

    public function requiresReference(): bool
    {
        return $this !== self::Cash;
    }
}
