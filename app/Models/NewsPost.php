<?php

namespace App\Models;

use App\Support\SlugGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class NewsPost extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'category',
        'title',
        'slug',
        'excerpt',
        'body',
        'photo',
        'published_at',
        'is_published',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $post): void {
            if (blank($post->slug)) {
                $post->slug = SlugGenerator::uniqueFor($post, (string) $post->title, 'news');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'published_at' => 'date',
            'is_published' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
