<?php

namespace App\Support;

use App\Models\Doctor;
use App\Models\Setting;
use Illuminate\Support\Collection;

final class PublicDoctorSchedule
{
    public const DEFAULT_TITLE = 'جدول مواعيد الأطباء اليومي';

    public const DEFAULT_SUBTITLE = 'اختر اليوم لمعرفة مواعيد تواجد الأطباء المتاحة والحجز المباشر برقم الدور';

    /**
     * Schema weekday order: 0 = Saturday .. 6 = Friday.
     *
     * @return array<int, string>
     */
    public static function weekdayOptions(): array
    {
        return [
            0 => 'السبت',
            1 => 'الأحد',
            2 => 'الإثنين',
            3 => 'الثلاثاء',
            4 => 'الأربعاء',
            5 => 'الخميس',
            6 => 'الجمعة',
        ];
    }

    /**
     * Build schedule items from currently available public doctors and their DoctorSchedule records.
     *
     * @return array<int, array{doctor_id: int, weekdays: array<int, int>, start_time: string, end_time: string, note: string, is_active: bool}>
     */
    public static function defaultItemsFromDoctors(): array
    {
        $doctors = Doctor::query()
            ->with(['specialty', 'schedules'])
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->get()
            ->sortBy([
                fn (Doctor $d): int => (int) ($d->specialty?->sort_order ?? 9999),
                fn (Doctor $d): int => $d->id,
            ]);

        $items = [];

        foreach ($doctors as $doctor) {
            $schedules = $doctor->schedules->sortBy('weekday');

            if ($schedules->isEmpty()) {
                $items[] = [
                    'doctor_id' => $doctor->id,
                    'weekdays' => range(0, 6),
                    'start_time' => '09:00',
                    'end_time' => '23:00',
                    'note' => '',
                    'is_active' => true,
                ];

                continue;
            }

            $grouped = $schedules->groupBy(fn ($s): string => substr((string) $s->start_time, 0, 5) . '|' . substr((string) $s->end_time, 0, 5));

            foreach ($grouped as $timeKey => $group) {
                [$start, $end] = explode('|', (string) $timeKey);
                $items[] = [
                    'doctor_id' => $doctor->id,
                    'weekdays' => $group->pluck('weekday')->map(fn ($w): int => (int) $w)->unique()->sort()->values()->all(),
                    'start_time' => $start ?: '09:00',
                    'end_time' => $end ?: '23:00',
                    'note' => '',
                    'is_active' => true,
                ];
            }
        }

        return $items;
    }

    /**
     * Items to load into ManageSettings Repeater (falls back to doctor defaults if never saved).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function configuredItemsForSettings(): array
    {
        $raw = Setting::getValue('public_doctor_schedule_items');

        if ($raw === null || trim((string) $raw) === '') {
            return Setting::query()->where('key', 'public_doctor_schedule_items')->exists()
                ? []
                : self::defaultItemsFromDoctors();
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? array_values($decoded) : self::defaultItemsFromDoctors();
    }

    /**
     * Normalize form state entries into clean storable array.
     *
     * @param  array<int|string, mixed>  $items
     * @return array<int, array{doctor_id: int, weekdays: array<int, int>, start_time: string, end_time: string, note: string, is_active: bool}>
     */
    public static function normalizeItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $doctorId = (int) ($item['doctor_id'] ?? 0);
            if ($doctorId <= 0) {
                continue;
            }

            $weekdays = collect($item['weekdays'] ?? [])
                ->map(fn ($w): int => (int) $w)
                ->filter(fn (int $w): bool => $w >= 0 && $w <= 6)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $normalized[] = [
                'doctor_id' => $doctorId,
                'weekdays' => $weekdays,
                'start_time' => self::normalizeTime($item['start_time'] ?? null, '09:00'),
                'end_time' => self::normalizeTime($item['end_time'] ?? null, '23:00'),
                'note' => trim((string) ($item['note'] ?? '')),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
            ];
        }

        return $normalized;
    }

    /**
     * Resolved public rows for homepage & booking schedule display.
     *
     * @return Collection<int, array{
     *     doctor: Doctor,
     *     doctor_id: int,
     *     specialty_id: int,
     *     specialty_name: string,
     *     fee_label: string,
     *     weekdays: array<int, int>,
     *     weekdays_label: string,
     *     start_time: string,
     *     end_time: string,
     *     time_label: string,
     *     note: string,
     * }>
     */
    public static function resolvedRowsForPublic(): Collection
    {
        if (! Setting::getBool('public_schedule_visible', true)) {
            return collect();
        }

        $items = self::normalizeItems(self::configuredItemsForSettings());
        $activeItems = array_values(array_filter(
            $items,
            fn (array $item): bool => $item['is_active'] && $item['weekdays'] !== [],
        ));

        if ($activeItems === []) {
            return collect();
        }

        $doctorIds = collect($activeItems)->pluck('doctor_id')->unique()->all();

        $doctors = Doctor::query()
            ->with('specialty')
            ->whereIn('id', $doctorIds)
            ->where('is_available', true)
            ->whereHas('specialty', fn ($q) => $q->publicVisible())
            ->get()
            ->keyBy('id');

        return collect($activeItems)
            ->map(function (array $item) use ($doctors): ?array {
                /** @var ?Doctor $doctor */
                $doctor = $doctors->get($item['doctor_id']);
                if (! $doctor || ! $doctor->specialty) {
                    return null;
                }

                return [
                    'doctor' => $doctor,
                    'doctor_id' => $doctor->id,
                    'specialty_id' => $doctor->specialty_id,
                    'specialty_name' => $doctor->specialty->name,
                    'fee_label' => $doctor->onlineFeeFormatted(),
                    'weekdays' => $item['weekdays'],
                    'weekdays_label' => self::formatWeekdaysLabel($item['weekdays']),
                    'start_time' => $item['start_time'],
                    'end_time' => $item['end_time'],
                    'time_label' => self::formatTimeRange($item['start_time'], $item['end_time']),
                    'note' => $item['note'],
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * @param  array<int, int>  $weekdays
     */
    public static function formatWeekdaysLabel(array $weekdays): string
    {
        if (count($weekdays) === 7) {
            return 'يومياً';
        }

        return collect($weekdays)
            ->map(fn (int $day): string => SlotFormatter::weekdayArabic($day))
            ->filter()
            ->implode('، ');
    }

    public static function formatTimeRange(string $start, string $end): string
    {
        if ($start === '00:00' && in_array($end, ['23:30', '23:59'], true)) {
            return 'متاح 24 ساعة';
        }

        return SlotFormatter::toArabic12h($start) . ' – ' . SlotFormatter::toArabic12h($end);
    }

    private static function normalizeTime(mixed $value, string $fallback): string
    {
        $str = substr(trim((string) $value), 0, 5);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $str) === 1 ? $str : $fallback;
    }
}
