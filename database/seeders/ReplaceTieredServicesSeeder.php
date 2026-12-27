<?php

namespace Database\Seeders;

use App\Enums\ServiceType;
use App\Models\Service;
use App\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReplaceTieredServicesSeeder extends Seeder
{
    public const MIN_EGP = 10;

    public const MAX_EGP = 20000;

    public const STEP_EGP = 10;

    public function run(): void
    {
        DB::transaction(function (): void {
            $definitions = [
                [
                    'lookup' => fn () => Specialty::withTrashed()
                        ->where('slug', 'dentistry')
                        ->orWhere('name', 'like', '%أسنان%')
                        ->orWhere('name', 'like', '%اسنان%')
                        ->first(),
                    'name' => 'الأسنان وتجميل الأسنان',
                    'slug' => 'dentistry',
                    'icon' => 'dentistry',
                    'default_commission_percent' => 45,
                    'service_prefix' => 'أسنان',
                    'code_prefix' => 'DEN',
                    'type' => ServiceType::Clinic->value,
                    'is_general' => false,
                    'is_supplies' => false,
                ],
                [
                    'lookup' => fn () => Specialty::withTrashed()
                        ->where('slug', 'emergency')
                        ->orWhere('name', 'like', '%طوارئ%')
                        ->first(),
                    'name' => 'الطوارئ',
                    'slug' => 'emergency',
                    'icon' => 'emergency',
                    'default_commission_percent' => 45,
                    'service_prefix' => 'طوارئ',
                    'code_prefix' => 'EM',
                    'type' => ServiceType::Clinic->value,
                    'is_general' => false,
                    'is_supplies' => false,
                ],
                [
                    'lookup' => fn () => Specialty::withTrashed()
                        ->whereIn('slug', ['maaml', 'lab'])
                        ->orWhere('name', 'like', '%معمل%')
                        ->first(),
                    'name' => 'معمل',
                    'slug' => 'maaml',
                    'icon' => 'biotech',
                    'default_commission_percent' => 25,
                    'service_prefix' => 'معمل',
                    'code_prefix' => 'LAB',
                    'type' => ServiceType::Lab->value,
                    'is_general' => false,
                    'is_supplies' => false,
                ],
                [
                    'lookup' => fn () => Specialty::withTrashed()
                        ->where('slug', 'supplies')
                        ->orWhereIn('name', ['المستلزمات', 'مستلزمات'])
                        ->first(),
                    'name' => 'المستلزمات',
                    'slug' => 'supplies',
                    'icon' => 'medical_services',
                    'default_commission_percent' => 0,
                    'service_prefix' => 'مستلزمات',
                    'code_prefix' => 'SUP',
                    'type' => ServiceType::Clinic->value,
                    'is_general' => true,
                    'is_supplies' => true,
                ],
            ];

            $resolved = [];
            $targetSpecialtyIds = [];

            foreach ($definitions as $def) {
                /** @var ?Specialty $specialty */
                $specialty = ($def['lookup'])();

                if ($specialty) {
                    if ($specialty->trashed()) {
                        $specialty->restore();
                    }
                    if (! $specialty->is_active) {
                        $specialty->forceFill(['is_active' => true])->save();
                    }
                } else {
                    $specialty = Specialty::query()->create([
                        'name' => $def['name'],
                        'slug' => $def['slug'],
                        'icon' => $def['icon'],
                        'default_commission_percent' => $def['default_commission_percent'],
                        'is_active' => true,
                    ]);
                }

                $targetSpecialtyIds[] = $specialty->id;
                $resolved[] = ['specialty' => $specialty, 'def' => $def];
            }

            // Permanently remove all old services for those 4 specialties (plus any supplies flags/codes)
            Service::withTrashed()
                ->where(function ($q) use ($targetSpecialtyIds): void {
                    $q->whereIn('specialty_id', $targetSpecialtyIds)
                        ->orWhere('is_supplies', true)
                        ->orWhere('code', 'like', 'DEN-%')
                        ->orWhere('code', 'like', 'EM-%')
                        ->orWhere('code', 'like', 'LAB-%')
                        ->orWhere('code', 'like', 'SUP-%');
                })
                ->forceDelete();

            $now = now();
            $rows = [];
            $steps = intdiv(self::MAX_EGP, self::STEP_EGP);

            foreach ($resolved as $entry) {
                /** @var Specialty $specialty */
                $specialty = $entry['specialty'];
                $def = $entry['def'];

                for ($i = 1; $i <= $steps; $i++) {
                    $pricePiasters = $i * self::STEP_EGP * 100;

                    $rows[] = [
                        'code' => $def['code_prefix'] . '-' . $i,
                        'type' => $def['type'],
                        'specialty_id' => $specialty->id,
                        'name' => $def['service_prefix'] . $i,
                        'details' => null,
                        'tests_count' => null,
                        'orig_price_piasters' => $pricePiasters,
                        'price_piasters' => $pricePiasters,
                        'fasting_hours' => 0,
                        'sample_type' => '—',
                        'turnaround' => 'نفس اليوم',
                        'is_featured' => false,
                        'is_active' => true,
                        'is_general' => $def['is_general'],
                        'is_supplies' => $def['is_supplies'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('services')->insert($chunk);
            }
        });
    }
}
