<?php

namespace App\Models;

use App\Casts\PercentCast;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\AppointmentType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Appointment extends Model
{
    use LogsActivity;

    protected $fillable = [
        'booking_code',
        'type',
        'source',
        'status',
        'patient_id',
        'patient_name',
        'patient_phone',
        'doctor_id',
        'nurse_id',
        'dental_lab_id',
        'lab_mode',
        'prosthetic_description',
        'address',
        'appointment_date',
        'slot_time',
        'queue_number',
        'subtotal_piasters',
        'home_visit_fee_piasters',
        'total_piasters',
        'consultation_fee_piasters',
        'consultation_commission_percent',
        'consultation_doctor_share_piasters',
        'consultation_center_share_piasters',
        'prosthetic_cost_piasters',
        'explicit_zero_cost',
        'zero_cost_reason',
        'supplies_cost_piasters',
        'nurse_fee_piasters',
        'doctor_commission_percent',
        'doctor_share_piasters',
        'center_share_piasters',
        'paid_piasters',
        'payment_status',
        'preferred_payment_method',
        'payment_reference_note',
        'pending_expires_at',
        'confirmed_at',
        'confirmed_by',
        'visited_at',
        'unpaid_visit_reason',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => AppointmentType::class,
            'source' => AppointmentSource::class,
            'status' => AppointmentStatus::class,
            'payment_status' => PaymentStatus::class,
            'preferred_payment_method' => PaymentMethod::class,
            'appointment_date' => 'date',
            'queue_number' => 'integer',
            'subtotal_piasters' => 'integer',
            'home_visit_fee_piasters' => 'integer',
            'total_piasters' => 'integer',
            'consultation_fee_piasters' => 'integer',
            'consultation_commission_percent' => PercentCast::class,
            'consultation_doctor_share_piasters' => 'integer',
            'consultation_center_share_piasters' => 'integer',
            'prosthetic_cost_piasters' => 'integer',
            'explicit_zero_cost' => 'boolean',
            'supplies_cost_piasters' => 'integer',
            'nurse_fee_piasters' => 'integer',
            'doctor_commission_percent' => PercentCast::class,
            'doctor_share_piasters' => 'integer',
            'center_share_piasters' => 'integer',
            'paid_piasters' => 'integer',
            'pending_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'visited_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status',
                'paid_piasters',
                'payment_status',
                'cancel_reason',
                'unpaid_visit_reason',
                'appointment_date',
                'slot_time',
            ])
            ->logOnlyDirty();
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function nurse(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'nurse_id');
    }

    public function staffEarnings(): HasMany
    {
        return $this->hasMany(StaffEarning::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function dentalLab(): BelongsTo
    {
        return $this->belongsTo(DentalLab::class);
    }

    public function dentalLabTransactions(): HasMany
    {
        return $this->hasMany(DentalLabTransaction::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(AppointmentItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_at')->orderByDesc('id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function getRemainingPiastersAttribute(): int
    {
        return max(0, $this->total_piasters - $this->paid_piasters);
    }

    public function earnedDoctorSharePiasters(): int
    {
        if ($this->status === AppointmentStatus::Cancelled) {
            return 0;
        }

        return app(\App\Services\CommissionCalculator::class)->cumulativeEarnedShares(
            (int) $this->total_piasters,
            (int) $this->paid_piasters,
            (int) $this->consultation_doctor_share_piasters,
            (int) $this->doctor_share_piasters,
            (int) $this->center_share_piasters,
        )['doctor'];
    }

    public function earnedCenterSharePiasters(): int
    {
        if ($this->status === AppointmentStatus::Cancelled) {
            return 0;
        }

        return app(\App\Services\CommissionCalculator::class)->cumulativeEarnedShares(
            (int) $this->total_piasters,
            (int) $this->paid_piasters,
            (int) $this->consultation_doctor_share_piasters,
            (int) $this->doctor_share_piasters,
            (int) $this->center_share_piasters,
        )['center'];
    }

    public function isLockedForEditing(): bool
    {
        return $this->status !== AppointmentStatus::Pending
            || $this->paid_piasters > 0
            || $this->payments()->exists();
    }
}
