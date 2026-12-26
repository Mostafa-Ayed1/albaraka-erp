<?php

namespace App\Models;

use App\Enums\ItemType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AppointmentItem extends Model
{
    protected $fillable = [
        'appointment_id',
        'service_id',
        'item_type',
        'is_supplies',
        'item_name_snapshot',
        'unit_price_piasters',
        'quantity',
        'line_total_piasters',
    ];

    protected function casts(): array
    {
        return [
            'item_type' => ItemType::class,
            'is_supplies' => 'boolean',
            'unit_price_piasters' => 'integer',
            'quantity' => 'integer',
            'line_total_piasters' => 'integer',
        ];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
