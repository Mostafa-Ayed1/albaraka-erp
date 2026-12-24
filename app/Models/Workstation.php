<?php

namespace App\Models;

use App\Enums\AppointmentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Workstation extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name',
        'floor',
        'code',
        'allow_lab',
        'allow_emergency',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'allow_lab' => 'boolean',
            'allow_emergency' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }

    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'specialty_workstation')->withTimestamps();
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_workstation')->withTimestamps();
    }

    /**
     * Scope an appointments query to the clinics and service types handled by a workstation capability set.
     *
     * @param  array<int, int>  $specialtyIds
     */
    public static function applyAppointmentScope(
        Builder $query,
        array $specialtyIds,
        bool $allowLab,
        bool $allowEmergency,
    ): Builder {
        return $query->where(function (Builder $q) use ($specialtyIds, $allowLab, $allowEmergency): void {
            if (! empty($specialtyIds)) {
                $q->orWhere(function (Builder $clinicQ) use ($specialtyIds): void {
                    $clinicQ->whereIn('appointments.type', [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value])
                        ->whereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $specialtyIds));
                });
            }

            if ($allowLab) {
                $q->orWhere(function (Builder $labQ) use ($specialtyIds): void {
                    $labQ->whereIn('appointments.type', [AppointmentType::Lab->value, AppointmentType::Home->value])
                        ->where(function (Builder $sub) use ($specialtyIds): void {
                            $sub->whereNull('appointments.doctor_id');
                            if (! empty($specialtyIds)) {
                                $sub->orWhereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $specialtyIds));
                            }
                        });
                });
            }

            if ($allowEmergency) {
                $q->orWhere(function (Builder $emQ) use ($specialtyIds): void {
                    $emQ->where('appointments.type', AppointmentType::Emergency->value)
                        ->where(function (Builder $sub) use ($specialtyIds): void {
                            $sub->whereNull('appointments.doctor_id');
                            if (! empty($specialtyIds)) {
                                $sub->orWhereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $specialtyIds));
                            }
                        });
                });
            }

            if (empty($specialtyIds) && ! $allowLab && ! $allowEmergency) {
                $q->whereRaw('1 = 0');
            }
        });
    }

    public function scopeAppointments(Builder $query): Builder
    {
        $specialtyIds = $this->relationLoaded('specialties')
            ? $this->specialties->pluck('id')->map(fn ($id): int => (int) $id)->all()
            : $this->specialties()->pluck('specialties.id')->map(fn ($id): int => (int) $id)->all();

        return self::applyAppointmentScope(
            $query,
            $specialtyIds,
            (bool) $this->allow_lab,
            (bool) $this->allow_emergency,
        );
    }

    public function displayLabel(): string
    {
        return filled($this->floor) ? "{$this->name} ({$this->floor})" : $this->name;
    }
}
