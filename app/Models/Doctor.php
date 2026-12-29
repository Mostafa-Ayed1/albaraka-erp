<?php

namespace App\Models;

use App\Casts\PercentCast;
use App\Support\Money;
use App\Support\SlotFormatter;
use App\Support\SlugGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Doctor extends Model
{
    use LogsActivity, SoftDeletes;

    protected $fillable = [
        'specialty_id',
        'name',
        'slug',
        'title',
        'bio',
        'photo',
        'fee_piasters',
        'commission_percent',
        'is_available',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $doctor): void {
            if (blank($doctor->slug)) {
                $doctor->slug = SlugGenerator::uniqueFor($doctor, (string) $doctor->name, 'doctor');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'fee_piasters' => 'integer',
            'commission_percent' => PercentCast::class,
            'is_available' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'specialty_id', 'fee_piasters', 'commission_percent', 'is_available'])
            ->logOnlyDirty();
    }

    public function specialty(): BelongsTo
    {
        return $this->belongsTo(Specialty::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(DoctorSchedule::class)->orderBy('weekday')->orderBy('start_time');
    }

    public function timeOffs(): HasMany
    {
        return $this->hasMany(DoctorTimeOff::class)->orderByDesc('date_from');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function scheduleText(): string
    {
        $schedules = $this->relationLoaded('schedules')
            ? $this->schedules
            : $this->schedules()->get();

        if ($schedules->isEmpty()) {
            return 'يتم تحديد المواعيد من الاستقبال';
        }

        $days = $schedules
            ->pluck('weekday')
            ->unique()
            ->sort()
            ->map(fn (int $day): string => SlotFormatter::weekdayArabic($day))
            ->implode('، ');

        $first = $schedules->sortBy('start_time')->first();
        $last = $schedules
            ->sortByDesc(fn ($s): string => ($s->end_time <= $s->start_time ? '1' : '0') . $s->end_time)
            ->first();

        $from = SlotFormatter::toArabicHourShort($first->start_time);
        $to = SlotFormatter::toArabicHourShort($last->end_time);

        return "{$days} • {$from} – {$to}";
    }

    public function onlineFeePiasters(): int
    {
        $this->loadMissing('specialty');

        if ($this->specialty?->consultation_fee_piasters !== null) {
            return (int) $this->specialty->consultation_fee_piasters;
        }

        return (int) $this->fee_piasters;
    }

    public function onlineFeeFormatted(): string
    {
        return Money::format($this->onlineFeePiasters());
    }

    public function feeFormatted(): string
    {
        return Money::format($this->fee_piasters);
    }

    public function effectiveFixedFeePiasters(): ?int
    {
        $this->loadMissing('specialty');

        $fixed = $this->specialty?->fixed_doctor_fee_piasters;

        return ($fixed !== null && $fixed > 0) ? (int) $fixed : null;
    }

    public function effectiveCommissionPercent(): int|float|null
    {
        if ($this->effectiveFixedFeePiasters() !== null) {
            return null;
        }

        $this->loadMissing('specialty');

        return $this->specialty?->default_commission_percent ?? $this->commission_percent;
    }

    public function initials(): string
    {
        $clean = preg_replace('/^(د\.|أ\.د\.|دكتور|أستاذ دكتور)\s*/u', '', trim($this->name)) ?? $this->name;
        $parts = preg_split('/\s+/u', trim($clean)) ?: [];
        $first = mb_substr($parts[0] ?? 'د', 0, 1);
        $second = mb_substr($parts[1] ?? '', 0, 1);

        return trim($first . ($second !== '' ? ' ' . $second : ''));
    }
}
