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

    /**
     * Build quick EGP numeric suggestions for HTML5 datalist inputs (allowing both free typing and quick pick).
     *
     * @return array<int, string>
     */
    public static function egpDatalistOptions(
        bool $allowZero = false,
        ?int $extraPiasters = null,
    ): array {
        $values = [];

        if ($allowZero) {
            $values[] = '0';
        }

        for ($v = 10; $v <= 500; $v += 10) {
            $values[] = (string) $v;
        }

        for ($v = 550; $v <= 2000; $v += 50) {
            $values[] = (string) $v;
        }

        foreach ([2500, 3000, 3500, 4000, 5000, 6000, 7000, 8000, 9000, 10000, 12000, 15000, 20000] as $v) {
            $values[] = (string) $v;
        }

        if ($extraPiasters !== null && $extraPiasters >= 0) {
            $extraVal = self::toEgpInput($extraPiasters);
            if (! in_array($extraVal, $values, true)) {
                $values[] = $extraVal;
            }
        }

        return $values;
    }
}
