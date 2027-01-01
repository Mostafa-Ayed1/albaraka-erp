<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class SupplyCompany extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'contact_person',
        'total_billed_piasters',
        'total_paid_piasters',
        'balance_piasters',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'total_billed_piasters' => 'integer',
            'total_paid_piasters' => 'integer',
            'balance_piasters' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'phone', 'contact_person', 'is_active'])
            ->logOnlyDirty();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(SupplyCompanyTransaction::class)->orderByDesc('occurred_at')->orderByDesc('id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class)->orderByDesc('expense_date')->orderByDesc('id');
    }
}
