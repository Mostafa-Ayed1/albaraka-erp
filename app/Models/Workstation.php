<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Workstation extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name',
        'floor',
        'code',
        'allow_lab',
        'allow_emergency',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'allow_lab' => 'boolean',
            'allow_emergency' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'specialty_workstation')->withTimestamps();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_workstation')->withTimestamps();
    }
}
