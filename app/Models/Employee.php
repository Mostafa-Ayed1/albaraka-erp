<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Employee extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'job_title',
        'national_id',
        'base_salary_piasters',
        'hire_date',
        'user_id',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'base_salary_piasters' => 'integer',
            'hire_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'phone', 'job_title', 'base_salary_piasters', 'is_active'])
            ->logOnlyDirty();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payrolls(): HasMany
    {
        return $this->hasMany(EmployeePayroll::class)->orderByDesc('month');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(EmployeeAdjustment::class)->orderByDesc('occurred_on')->orderByDesc('id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(StaffEarning::class)->orderByDesc('earned_at')->orderByDesc('id');
    }
}
