<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\SupplyCompanyTransactionKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplyCompanyTransaction extends Model
{
    protected $fillable = [
        'supply_company_id',
        'expense_id',
        'kind',
        'amount_piasters',
        'description',
        'payment_method',
        'reference',
        'recorded_by',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => SupplyCompanyTransactionKind::class,
            'payment_method' => PaymentMethod::class,
            'amount_piasters' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function supplyCompany(): BelongsTo
    {
        return $this->belongsTo(SupplyCompany::class);
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
