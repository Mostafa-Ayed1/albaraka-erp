<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * @implements CastsAttributes<int|float|null, int|float|string|null>
 */
class PercentCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        $rounded = round((float) $value, 2);

        return abs($rounded - round($rounded)) < 0.0001
            ? (int) round($rounded)
            : $rounded;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round(max(0.0, min(100.0, (float) $value)), 2);
    }
}
