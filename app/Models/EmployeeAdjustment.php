<?php

namespace App\Models;

use App\Enums\AdjustmentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class EmployeeAdjustment extends Model
{
    use LogsActivity;

    protected $fillable = [
        'employee_payroll_id',
        'employee_id',
        'month',
        'kind',
        'amount_piasters',
        'reason',
        'occurred_on',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'kind' => AdjustmentKind::class,
            'amount_piasters' => 'integer',
            'occurred_on' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['kind', 'amount_piasters', 'reason', 'occurred_on'])
            ->logOnlyDirty();
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(EmployeePayroll::class, 'employee_payroll_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
