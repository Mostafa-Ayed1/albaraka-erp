<?php

namespace App\Support;

final class Money
{
    public static function toPiasters(string|int|float|null $egp): int
    {
        if ($egp === null || $egp === '') {
            return 0;
        }

        return (int) round(((float) $egp) * 100);
    }

    public static function toEgp(int $piasters): float
    {
        return $piasters / 100;
    }

    public static function toEgpInput(int $piasters): string
    {
        $whole = intdiv($piasters, 100);
        $rem = abs($piasters % 100);

        if ($rem === 0) {
            return (string) $whole;
        }

        return sprintf('%d.%02d', $whole, $rem);
    }

    public static function format(int $piasters): string
    {
        $sign = $piasters < 0 ? '-' : '';
        $abs = abs($piasters);
        $whole = intdiv($abs, 100);
        $rem = $abs % 100;

        $formattedWhole = number_format($whole, 0, '.', ',');

        if ($rem === 0) {
            return "{$sign}{$formattedWhole} ج.م";
        }

        return sprintf('%s%s.%02d ج.م', $sign, $formattedWhole, $rem);
    }
}
