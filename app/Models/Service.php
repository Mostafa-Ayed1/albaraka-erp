<?php

namespace App\Models;

use App\Enums\ServiceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Service extends Model
{
    use LogsActivity, SoftDeletes;

    protected $attributes = [
        'type' => ServiceType::Clinic->value,
        'orig_price_piasters' => 0,
        'fasting_hours' => 0,
        'sample_type' => '—',
        'turnaround' => 'نفس اليوم',
        'is_featured' => false,
        'is_active' => true,
        'is_general' => false,
        'is_supplies' => false,
    ];

    protected $fillable = [
        'code',
        'type',
        'specialty_id',
        'name',
        'details',
        'tests_count',
        'orig_price_piasters',
        'price_piasters',
        'fasting_hours',
        'sample_type',
        'turnaround',
        'is_featured',
        'is_active',
        'is_general',
        'is_supplies',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $service): void {
            if ($service->specialty_id !== null) {
                $spec = Specialty::query()->find($service->specialty_id, ['id', 'slug', 'name']);

                if ($spec && ($spec->slug === 'khdmat-aaam' || $spec->name === 'خدمات عامة')) {
                    $service->is_general = true;
                }

                if ($spec && ($spec->slug === 'supplies' || in_array($spec->name, ['المستلزمات', 'مستلزمات'], true))) {
                    $service->is_supplies = true;
                    $service->is_general = true;
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => ServiceType::class,
            'specialty_id' => 'integer',
            'tests_count' => 'integer',
            'orig_price_piasters' => 'integer',
            'price_piasters' => 'integer',
            'fasting_hours' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
            'is_general' => 'boolean',
            'is_supplies' => 'boolean',
        ];
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    public function isSuppliesService(): bool
    {
        if ($this->is_supplies) {
            return true;
        }

        $this->loadMissing('specialty');

        return $this->specialty !== null && (
            $this->specialty->slug === 'supplies'
            || in_array($this->specialty->name, ['المستلزمات', 'مستلزمات'], true)
        );
    }

    public function scopeForSpecialty(Builder $query, ?int $specialtyId): Builder
    {
        $query->where('is_active', true);

        if ($specialtyId === null) {
            return $query;
        }

        $specialty = Specialty::query()->find($specialtyId, ['id', 'name', 'slug']);
        $isLabOrRadiology = $specialty && (
            in_array($specialty->slug, ['maaml', 'ashaa', 'lab', 'radiology'], true)
            || str_contains($specialty->name, 'معمل')
            || str_contains($specialty->name, 'تحاليل')
            || str_contains($specialty->name, 'أشعة')
            || str_contains($specialty->name, 'اشعة')
        );

        if ($isLabOrRadiology) {
            return $query->where(function (Builder $q) use ($specialtyId): void {
                $q->where('specialty_id', $specialtyId)
                    ->orWhere('is_supplies', true);
            });
        }

        return $query->where(function (Builder $q) use ($specialtyId): void {
            $q->where('specialty_id', $specialtyId)
                ->orWhere('is_general', true)
                ->orWhere('is_supplies', true)
                ->orWhereHas('specialty', fn (Builder $sq) => $sq
                    ->whereIn('slug', ['khdmat-aaam', 'supplies'])
                    ->orWhereIn('name', ['خدمات عامة', 'المستلزمات', 'مستلزمات']));
        });
    }

    public function scopePublicCatalog(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->whereNull('specialty_id')
            ->whereIn('type', [ServiceType::Package->value, ServiceType::Lab->value])
            ->where('name', 'not like', '%أشعة%')
            ->where('name', 'not like', '%اشعة%');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
