<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Expense extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'appointment_id',
        'employee_id',
        'employee_adjustment_id',
        'supply_company_id',
        'supply_company_transaction_id',
        'category',
        'title',
        'amount_piasters',
        'payment_method',
        'reference',
        'expense_date',
        'notes',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'payment_method' => PaymentMethod::class,
            'amount_piasters' => 'integer',
            'expense_date' => 'date',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function employeeAdjustment(): BelongsTo
    {
        return $this->belongsTo(EmployeeAdjustment::class);
    }

    public function supplyCompany(): BelongsTo
    {
        return $this->belongsTo(SupplyCompany::class);
    }

    public function supplyCompanyTransaction(): BelongsTo
    {
        return $this->belongsTo(SupplyCompanyTransaction::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
