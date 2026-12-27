<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PartnerKind: string implements HasLabel, HasColor
{
    case Prosthetic = 'prosthetic';
    case ExternalLab = 'external_lab';

    public function getLabel(): string
    {
        return match ($this) {
            self::Prosthetic => 'شركة تركيبات',
            self::ExternalLab => 'مركز أشعة / معمل خارجي',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Prosthetic => 'warning',
            self::ExternalLab => 'info',
        };
    }

    /**
     * Amount (in piasters) deducted from the linked doctor's fees for a partner payment.
     */
    public function doctorDeductionPiasters(int $amountPiasters): int
    {
        $amount = max(0, $amountPiasters);

        return match ($this) {
            self::Prosthetic => $amount,
            self::ExternalLab => intdiv(($amount * 25) + 50, 100),
        };
    }
}
