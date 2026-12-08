<?php

namespace App\Models;

use App\Enums\ServiceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Service extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'type',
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
    ];

    protected function casts(): array
    {
        return [
            'type' => ServiceType::class,
            'tests_count' => 'integer',
            'orig_price_piasters' => 'integer',
            'price_piasters' => 'integer',
            'fasting_hours' => 'integer',
            'is_featured' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
