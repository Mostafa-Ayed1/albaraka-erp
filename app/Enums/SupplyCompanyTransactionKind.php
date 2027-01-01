<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SupplyCompanyTransactionKind: string implements HasLabel, HasColor
{
    case Charge = 'charge';
    case Payment = 'payment';
    case Reversal = 'reversal';

    public function getLabel(): string
    {
        return match ($this) {
            self::Charge => 'فاتورة مشتريات (مستحق)',
            self::Payment => 'دفعة سداد',
            self::Reversal => 'إلغاء / تسوية',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Charge => 'warning',
            self::Payment => 'success',
            self::Reversal => 'danger',
        };
    }
}
