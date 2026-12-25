<?php

namespace Database\Seeders;

use App\Enums\ServiceType;
use App\Models\Doctor;
use App\Models\Service;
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

            // Move any service whose name contains "تمريض" to the Nursing specialty
            Service::withTrashed()
                ->where('name', 'like', '%تمريض%')
                ->update([
                    'specialty_id' => $nursing->id,
                    'is_general' => false,
                    'is_active' => true,
                    'deleted_at' => null,
                    'updated_at' => now(),
                ]);

            // Ensure required Nursing services & exact prices (in piasters)
            $nursingCatalog = [
                [
                    'match_names' => ['حقنة'],
                    'name' => 'حقنة',
                    'price_piasters' => 2000,
                    'code' => 'NUR-INJ',
                ],
                [
                    'match_names' => ['كلونه', 'كلونة', 'كانيولا'],
                    'name' => 'كلونه',
                    'price_piasters' => 5000,
                    'code' => 'NUR-CAN',
                ],
                [
                    'match_names' => ['تعليق محلول عادي (تمريض)', 'محلول عادي'],
                    'name' => 'تعليق محلول عادي (تمريض)',
                    'price_piasters' => 10000,
                    'code' => '40',
                ],
                [
                    'match_names' => ['تعليق محلول حديد (تمريض)', 'محلول حديد'],
                    'name' => 'تعليق محلول حديد (تمريض)',
                    'price_piasters' => 30000,
                    'code' => '42',
                ],
            ];

            foreach ($nursingCatalog as $item) {
                $existing = Service::withTrashed()
                    ->where('specialty_id', $nursing->id)
                    ->where(function ($q) use ($item): void {
                        $q->where('code', $item['code']);
                        foreach ($item['match_names'] as $candidate) {
                            $q->orWhere('name', $candidate);
                        }
                    })
                    ->first();

                if ($existing) {
                    if ($existing->trashed()) {
                        $existing->restore();
                    }

                    $existing->forceFill([
                        'specialty_id' => $nursing->id,
                        'price_piasters' => $item['price_piasters'],
                        'is_general' => false,
                        'is_active' => true,
                    ])->save();
                } else {
                    Service::query()->create([
                        'code' => $item['code'],
                        'type' => ServiceType::Clinic->value,
                        'specialty_id' => $nursing->id,
                        'name' => $item['name'],
                        'price_piasters' => $item['price_piasters'],
                        'is_general' => false,
                        'is_active' => true,
                    ]);
                }
            }
        });
    }
}
