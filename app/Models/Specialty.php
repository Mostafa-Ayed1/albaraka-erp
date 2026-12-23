<?php

namespace App\Models;

use App\Support\SlugGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Specialty extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'icon',
        'description',
        'fee_range_label',
        'default_commission_percent',
        'is_active',
        'sort_order',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $specialty): void {
            if (blank($specialty->slug)) {
                $specialty->slug = SlugGenerator::uniqueFor($specialty, (string) $specialty->name, 'specialty');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'default_commission_percent' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function doctors(): HasMany
    {
        return $this->hasMany(Doctor::class);
    }

    public function availableDoctors(): HasMany
    {
        return $this->hasMany(Doctor::class)->where('is_available', true);
    }

    public function workstations(): BelongsToMany
    {
        return $this->belongsToMany(Workstation::class, 'specialty_workstation')->withTimestamps();
    }
}
