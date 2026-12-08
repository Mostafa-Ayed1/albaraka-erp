<?php

namespace App\Models;

use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class Payment extends Model
{
    protected $fillable = [
        'appointment_id',
        'kind',
        'amount_piasters',
        'method',
        'reference',
        'note',
        'received_by',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class,
            'method' => PaymentMethod::class,
            'amount_piasters' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('سجلات المدفوعات غير قابلة للتعديل.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('سجلات المدفوعات غير قابلة للحذف.');
        });
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
