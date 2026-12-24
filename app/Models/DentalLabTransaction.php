<?php

namespace App\Models;

use App\Enums\DentalLabTransactionKind;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class DentalLabTransaction extends Model
{
    protected $fillable = [
        'dental_lab_id',
        'appointment_id',
        'doctor_id',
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
            'kind' => DentalLabTransactionKind::class,
            'payment_method' => PaymentMethod::class,
            'amount_piasters' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('حركات حساب شركة التركيبات غير قابلة للتعديل.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('حركات حساب شركة التركيبات غير قابلة للحذف.');
        });
    }

    public function dentalLab(): BelongsTo
    {
        return $this->belongsTo(DentalLab::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
