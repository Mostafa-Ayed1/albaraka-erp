<?php

namespace App\Models;

use App\Enums\AppointmentType;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasAnyRole(['owner', 'reception']);
    }

    public function workstations(): BelongsToMany
    {
        return $this->belongsToMany(Workstation::class, 'user_workstation')->withTimestamps();
    }

    public function hasWorkstationRestrictions(): bool
    {
        if ($this->hasRole('owner')) {
            return false;
        }

        return $this->workstations()->exists();
    }

    /**
     * @return array<int, int>|null Null means unrestricted (owner or no assigned workstations)
     */
    public function allowedSpecialtyIds(): ?array
    {
        if (! $this->hasWorkstationRestrictions()) {
            return null;
        }

        return $this->workstations()
            ->where('workstations.is_active', true)
            ->join('specialty_workstation', 'specialty_workstation.workstation_id', '=', 'workstations.id')
            ->pluck('specialty_workstation.specialty_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function canBookLabOnWorkstations(): bool
    {
        if (! $this->hasWorkstationRestrictions()) {
            return true;
        }

        return $this->workstations()
            ->where('workstations.is_active', true)
            ->where('workstations.allow_lab', true)
            ->exists();
    }

    public function canBookEmergencyOnWorkstations(): bool
    {
        if (! $this->hasWorkstationRestrictions()) {
            return true;
        }

        return $this->workstations()
            ->where('workstations.is_active', true)
            ->where('workstations.allow_emergency', true)
            ->exists();
    }

    public function canAccessSpecialtyId(?int $specialtyId): bool
    {
        $allowed = $this->allowedSpecialtyIds();
        if ($allowed === null) {
            return true;
        }

        return $specialtyId !== null && in_array($specialtyId, $allowed, true);
    }

    public function canAccessDoctor(?Doctor $doctor): bool
    {
        if (! $this->hasWorkstationRestrictions()) {
            return true;
        }

        return $doctor !== null && $this->canAccessSpecialtyId($doctor->specialty_id);
    }

    public function canAccessAppointment(Appointment $appointment): bool
    {
        if (! $this->hasWorkstationRestrictions()) {
            return true;
        }

        $type = $appointment->type;

        if (in_array($type, [AppointmentType::Lab, AppointmentType::Home], true)) {
            if (! $this->canBookLabOnWorkstations()) {
                return false;
            }
            if ($appointment->doctor_id !== null) {
                $appointment->loadMissing('doctor');

                return $this->canAccessDoctor($appointment->doctor);
            }

            return true;
        }

        if ($type === AppointmentType::Emergency) {
            if (! $this->canBookEmergencyOnWorkstations()) {
                return false;
            }
            if ($appointment->doctor_id !== null) {
                $appointment->loadMissing('doctor');

                return $this->canAccessDoctor($appointment->doctor);
            }

            return true;
        }

        $appointment->loadMissing('doctor');

        return $this->canAccessDoctor($appointment->doctor);
    }

    public function scopeAccessibleAppointments(Builder $query): Builder
    {
        if (! $this->hasWorkstationRestrictions()) {
            return $query;
        }

        $allowedIds = $this->allowedSpecialtyIds() ?? [];
        $allowLab = $this->canBookLabOnWorkstations();
        $allowEmergency = $this->canBookEmergencyOnWorkstations();

        return $query->where(function (Builder $q) use ($allowedIds, $allowLab, $allowEmergency): void {
            if (! empty($allowedIds)) {
                $q->orWhere(function (Builder $clinicQ) use ($allowedIds): void {
                    $clinicQ->whereIn('appointments.type', [AppointmentType::Clinic->value, AppointmentType::Prosthetic->value])
                        ->whereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $allowedIds));
                });
            }

            if ($allowLab) {
                $q->orWhere(function (Builder $labQ) use ($allowedIds): void {
                    $labQ->whereIn('appointments.type', [AppointmentType::Lab->value, AppointmentType::Home->value])
                        ->where(function (Builder $sub) use ($allowedIds): void {
                            $sub->whereNull('appointments.doctor_id');
                            if (! empty($allowedIds)) {
                                $sub->orWhereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $allowedIds));
                            }
                        });
                });
            }

            if ($allowEmergency) {
                $q->orWhere(function (Builder $emQ) use ($allowedIds): void {
                    $emQ->where('appointments.type', AppointmentType::Emergency->value)
                        ->where(function (Builder $sub) use ($allowedIds): void {
                            $sub->whereNull('appointments.doctor_id');
                            if (! empty($allowedIds)) {
                                $sub->orWhereHas('doctor', fn (Builder $dq) => $dq->whereIn('specialty_id', $allowedIds));
                            }
                        });
                });
            }

            if (empty($allowedIds) && ! $allowLab && ! $allowEmergency) {
                $q->whereRaw('1 = 0');
            }
        });
    }
}
