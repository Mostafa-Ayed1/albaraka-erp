<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AddSuppliesSpecialtySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $supplies = Specialty::withTrashed()
                ->where(fn ($q) => $q->where('slug', 'supplies')->orWhereIn('name', ['المستلزمات', 'مستلزمات']))
                ->first();

            if ($supplies) {
                if ($supplies->trashed()) {
                    $supplies->restore();
                }

                $supplies->forceFill([
                    'name' => 'المستلزمات',
                    'default_commission_percent' => 0,
                    'fixed_doctor_fee_piasters' => null,
                    'is_active' => true,
                ])->save();
            } else {
                $supplies = Specialty::query()->create([
                    'name' => 'المستلزمات',
                    'slug' => 'supplies',
                    'icon' => 'medical_services',
                    'description' => 'مستلزمات طبية تضاف للفاتورة بدون نسبة للطبيب.',
                    'default_commission_percent' => 0,
                    'fixed_doctor_fee_piasters' => null,
                    'is_active' => true,
                ]);
            }

            Service::withTrashed()
                ->where(fn ($q) => $q->where('name', 'like', '%مستلزم%')->orWhere('is_supplies', true))
                ->update([
                    'specialty_id' => $supplies->id,
                    'is_supplies' => true,
                    'is_general' => true,
                    'updated_at' => now(),
                ]);
        });
    }
}
