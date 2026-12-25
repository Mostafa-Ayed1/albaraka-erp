<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AddNursingSpecialtySeeder extends Seeder
{
    /**
     * Doctors that must remain in Emergency specialty.
     *
     * @var array<int, string>
     */
    private const KEEP_IN_EMERGENCY = [
        'السيد لاشين (الطوارئ)',
        'سيد لاشين',
        'محمد فهمي',
        'محمود فهمي',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $nursing = Specialty::withTrashed()
                ->where(fn ($q) => $q->where('slug', 'nursing')->orWhere('name', 'التمريض'))
                ->first();

            if ($nursing) {
                if ($nursing->trashed()) {
                    $nursing->restore();
                }

                $nursing->forceFill([
                    'name' => 'التمريض',
                    'default_commission_percent' => null,
                    'fixed_doctor_fee_piasters' => 500,
                    'is_active' => true,
                ])->save();
            } else {
                $nursing = Specialty::query()->create([
                    'name' => 'التمريض',
                    'slug' => 'nursing',
                    'icon' => 'medical_services',
                    'description' => 'خدمات التمريض والغيارات والمحاليل.',
                    'default_commission_percent' => null,
                    'fixed_doctor_fee_piasters' => 500,
                    'is_active' => true,
                ]);
            }

            $emergencyIds = Specialty::withTrashed()
                ->where(fn ($q) => $q->where('slug', 'emergency')->orWhere('name', 'الطوارئ'))
                ->pluck('id')
                ->all();

            if (! empty($emergencyIds)) {
                Doctor::withTrashed()
                    ->whereIn('specialty_id', $emergencyIds)
                    ->whereNotIn('name', self::KEEP_IN_EMERGENCY)
                    ->update([
                        'specialty_id' => $nursing->id,
                        'updated_at' => now(),
                    ]);
            }
        });
    }
}
