<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class EmployeePayroll extends Model
{
    use LogsActivity;

    protected $fillable = [
        'employee_id',
        'month',
        'base_salary_piasters',
        'advances_piasters',
        'penalties_piasters',
        'bonuses_piasters',
        'net_salary_piasters',
        'status',
        'paid_at',
        'paid_by',
        'payment_method',
        'payment_reference',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'base_salary_piasters' => 'integer',
            'advances_piasters' => 'integer',
            'penalties_piasters' => 'integer',
            'bonuses_piasters' => 'integer',
            'net_salary_piasters' => 'integer',
            'status' => PayrollStatus::class,
            'payment_method' => PaymentMethod::class,
            'paid_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'advances_piasters',
                'penalties_piasters',
                'bonuses_piasters',
                'net_salary_piasters',
                'status',
                'payment_method',
                'payment_reference',
            ])
            ->logOnlyDirty();
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(EmployeeAdjustment::class)->orderByDesc('occurred_on')->orderByDesc('id');
    }
}
