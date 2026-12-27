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

        $formattedWhole = (string) $whole;

        if ($rem === 0) {
            return "{$sign}{$formattedWhole} ج.م";
        }

        return sprintf('%s%s.%02d ج.م', $sign, $formattedWhole, $rem);
    }

    public static function formatPercent(float|int|null $percent): string
    {
        if ($percent === null) {
            return '0';
        }

        $formatted = number_format((float) $percent, 2, '.', '');
        $trimmed = rtrim(rtrim($formatted, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    /**
     * Build EGP dropdown options from $min to $max in $step increments.
     *
     * @return array<string, string>
     */
    public static function egpSelectOptions(
        bool $allowZero = false,
        ?int $extraPiasters = null,
        int $min = 10,
        int $max = 10000,
        int $step = 10,
    ): array {
        $options = [];

        if ($allowZero) {
            $options['0'] = '0 ج.م';
        }

        for ($value = $min; $value <= $max; $value += $step) {
            $options[(string) $value] = "{$value} ج.م";
        }

        if ($extraPiasters !== null && $extraPiasters >= 0) {
            $extraKey = self::toEgpInput($extraPiasters);
            if (! isset($options[$extraKey])) {
                $options[$extraKey] = self::format($extraPiasters);
            }
        }

        return $options;
    }
}
