<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

final class SlugGenerator
{
    public static function uniqueFor(Model $model, string $sourceText, string $prefix): string
    {
        $base = Str::slug($sourceText);
        if ($base === '') {
            $base = $prefix . '-' . strtolower(Str::random(6));
        }

        $candidate = $base;
        $counter = 2;

        while (self::slugExists($model, $candidate)) {
            $candidate = "{$base}-{$counter}";
            $counter++;
        }

        return $candidate;
    }

    private static function slugExists(Model $model, string $slug): bool
    {
        $query = in_array(SoftDeletes::class, class_uses_recursive($model), true)
            ? $model->newQuery()->withTrashed()
            : $model->newQuery();

        if ($model->exists) {
            $query->whereKeyNot($model->getKey());
        }

        return $query->where('slug', $slug)->exists();
    }
}
