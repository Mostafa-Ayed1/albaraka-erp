<?php

namespace App\Support;

final class SlotFormatter
{
    public static function toArabic12h(?string $hhmm): string
    {
        if (! $hhmm || ! preg_match('/^(\d{2}):(\d{2})$/', $hhmm, $m)) {
            return (string) $hhmm;
        }

        $hour = (int) $m[1];
        $minute = $m[2];

        $period = $hour >= 12 ? 'م' : 'ص';
        $hour12 = $hour % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }

        return sprintf('%02d:%s %s', $hour12, $minute, $period);
    }

    /**
     * Dropdown options for doctor schedules (keys = 24h "HH:MM", labels = "05:00 مسائي").
     *
     * @return array<string, string>
     */
    public static function scheduleTimeOptions(int $stepMinutes = 30, ?string $extraTime = null): array
    {
        $options = [];
        $step = max(5, $stepMinutes);

        // Start listing from 08:00 AM through 23:30, then 00:00 through 07:30
        for ($offset = 480; $offset < 1440 + 480; $offset += $step) {
            $totalMins = $offset % 1440;
            $h = intdiv($totalMins, 60);
            $m = $totalMins % 60;
            $key = sprintf('%02d:%02d', $h, $m);
            $options[$key] = self::toArabicPeriodLabel($key);
        }

        if ($extraTime !== null && $extraTime !== '' && ! isset($options[$extraTime]) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $extraTime) === 1) {
            $options[$extraTime] = self::toArabicPeriodLabel($extraTime);
        }

        return $options;
    }

    public static function toArabicPeriodLabel(?string $hhmm): string
    {
        if (! $hhmm || ! preg_match('/^(\d{2}):(\d{2})$/', $hhmm, $m)) {
            return (string) $hhmm;
        }

        $hour = (int) $m[1];
        $minute = $m[2];
        $period = $hour >= 12 ? 'مسائي' : 'صباحي';
        $hour12 = $hour % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }

        return sprintf('%02d:%s %s', $hour12, $minute, $period);
    }

    public static function toArabicHourShort(string $hhmm): string
    {
        if (! preg_match('/^(\d{2}):(\d{2})$/', $hhmm, $m)) {
            return $hhmm;
        }

        $hour = (int) $m[1];
        $minute = (int) $m[2];
        $period = $hour >= 12 ? 'م' : 'ص';
        $hour12 = $hour % 12;
        if ($hour12 === 0) {
            $hour12 = 12;
        }

        if ($minute === 0) {
            return "{$hour12} {$period}";
        }

        return sprintf('%d:%02d %s', $hour12, $minute, $period);
    }

    public static function weekdayArabic(int $weekday): string
    {
        return match ($weekday) {
            0 => 'السبت',
            1 => 'الأحد',
            2 => 'الإثنين',
            3 => 'الثلاثاء',
            4 => 'الأربعاء',
            5 => 'الخميس',
            6 => 'الجمعة',
            default => '',
        };
    }

    /**
     * Convert Carbon dayOfWeek (0 = Sunday .. 6 = Saturday) to our schema weekday (0 = Saturday .. 6 = Friday).
     */
    public static function carbonDayToWeekday(int $carbonDayOfWeek): int
    {
        return ($carbonDayOfWeek + 1) % 7;
    }
}
