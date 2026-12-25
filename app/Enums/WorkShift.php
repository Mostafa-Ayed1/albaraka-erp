<?php

namespace App\Enums;

use Carbon\Carbon;
use Filament\Support\Contracts\HasLabel;

enum WorkShift: string implements HasLabel
{
    case Morning = 'morning';
    case Evening = 'evening';
    case Night = 'night';

    public function getLabel(): string
    {
        return $this->shortLabel() . ' (' . $this->timeRangeLabel() . ')';
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Morning => 'الشيفت الصباحي',
            self::Evening => 'الشيفت المسائي',
            self::Night => 'الشيفت الليلي',
        };
    }

    public function timeRangeLabel(): string
    {
        return match ($this) {
            self::Morning => '08:00 ص – 04:00 م',
            self::Evening => '04:00 م – 12:00 ص',
            self::Night => '12:00 ص – 08:00 ص',
        };
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function slotTimeBounds(): array
    {
        return match ($this) {
            self::Morning => ['08:00', '15:59'],
            self::Evening => ['16:00', '23:59'],
            self::Night => ['00:00', '07:59'],
        };
    }

    public static function fromHour(int $hour): self
    {
        if ($hour >= 8 && $hour < 16) {
            return self::Morning;
        }

        if ($hour >= 16 && $hour < 24) {
            return self::Evening;
        }

        return self::Night;
    }

    public static function fromSlotTime(?string $slotTime): self
    {
        $clean = trim((string) $slotTime);
        if (preg_match('/^(\d{1,2}):/', $clean, $m) === 1) {
            return self::fromHour((int) $m[1]);
        }

        return self::Morning;
    }

    public static function fromCarbon(Carbon $dt): self
    {
        return self::fromHour($dt->copy()->setTimezone('Africa/Cairo')->hour);
    }

    public static function fromDateAndCreatedAt(Carbon $date, ?Carbon $createdAt): self
    {
        if ($createdAt !== null) {
            $cairoCreated = $createdAt->copy()->setTimezone('Africa/Cairo');
            if ($cairoCreated->toDateString() === $date->toDateString()) {
                return self::fromHour($cairoCreated->hour);
            }
        }

        return self::Morning;
    }

    public static function tryFromNullable(?string $value): ?self
    {
        if ($value === null || $value === '' || $value === 'all') {
            return null;
        }

        return self::tryFrom($value);
    }

    /**
     * @return array{0: Carbon, 1: Carbon} [inclusiveStartUtc, exclusiveEndUtc]
     */
    public function cairoRangeForDate(Carbon|string $date): array
    {
        $day = ($date instanceof Carbon ? $date->copy() : Carbon::parse($date, 'Africa/Cairo'))
            ->setTimezone('Africa/Cairo')
            ->startOfDay();

        return match ($this) {
            self::Morning => [$day->copy()->setTime(8, 0, 0)->utc(), $day->copy()->setTime(16, 0, 0)->utc()],
            self::Evening => [$day->copy()->setTime(16, 0, 0)->utc(), $day->copy()->addDay()->setTime(0, 0, 0)->utc()],
            self::Night => [$day->copy()->setTime(0, 0, 0)->utc(), $day->copy()->setTime(8, 0, 0)->utc()],
        };
    }
}
