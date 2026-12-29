<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    public const ALL_KEYS = [
        'topbar_visible',
        'topbar_message',
        'phone_booking',
        'phone_whatsapp',
        'payment_transfer_phone',
        'email',
        'address',
        'working_hours',
        'map_url',
        'home_visit_fee_piasters',
        'pending_hold_hours',
        'booking_max_days_ahead',
        'booking_lead_minutes',
        'max_active_pending_per_phone',
        'public_schedule_visible',
        'public_schedule_title',
        'public_schedule_subtitle',
        'public_doctor_schedule_items',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever("setting.{$key}", function () use ($key, $default) {
            $record = static::query()->where('key', $key)->first();

            return $record ? $record->value : $default;
        });
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $val = static::getValue($key, $default);

        return is_numeric($val) ? (int) $val : $default;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = static::getValue($key, $default ? '1' : '0');

        return in_array((string) $val, ['1', 'true', 'yes', 'on'], true);
    }

    public static function setValue(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value === null ? null : (string) $value],
        );

        Cache::forget("setting.{$key}");
        Cache::forget('settings.all');
    }

    public static function allCached(): array
    {
        return Cache::rememberForever('settings.all', function (): array {
            return static::query()->pluck('value', 'key')->all();
        });
    }
}
