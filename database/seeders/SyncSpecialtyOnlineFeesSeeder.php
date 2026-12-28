<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Specialty;
use Illuminate\Database\Seeder;

class SyncSpecialtyOnlineFeesSeeder extends Seeder
{
    /**
     * Fallback consultation prices (in piasters) from services_master.xlsx / ImportServicesFromSheetSeeder
     * for specialties whose services were replaced by tiered lists or detached from old IDs.
     *
     * @var array<string, int>
     */
    private const SHEET_CONSULTATION_FEES_PIASTERS = [
        'internal-medicine' => 20000,
        'obgyn' => 21000,
        'orthopedics' => 21000,
        'dentistry' => 7000,
        'dermatology' => 18000,
        'emergency' => 15000,
        'aalag-tbyaay' => 13000,
        'rmd' => 18000,
        'mkh-oaaasab' => 30000,
        'almkh-oalaaasab' => 30000,
        'anf-oathn-ohngr' => 18000,
        'anf-oathn-ohngrh' => 18000,
        'msalk-boly' => 21000,
    ];

    public function run(): void
    {
        $specialties = Specialty::query()
            ->whereNull('consultation_fee_piasters')
            ->get();

        foreach ($specialties as $specialty) {
            if (! $specialty->isPublicVisible() || in_array($specialty->slug, ['ashaa', 'maaml', 'supplies', 'astkbal'], true)) {
                continue;
            }

            $feePiasters = $this->resolveFromServicesTable($specialty)
                ?? (self::SHEET_CONSULTATION_FEES_PIASTERS[$specialty->slug] ?? null);

            if ($feePiasters !== null && $feePiasters > 0) {
                $specialty->update(['consultation_fee_piasters' => $feePiasters]);
            }
        }
    }

    private function resolveFromServicesTable(Specialty $specialty): ?int
    {
        $candidate = Service::query()
            ->where('specialty_id', $specialty->id)
            ->where('is_active', true)
            ->where('price_piasters', '>', 0)
            ->where('name', 'like', '%كشف%')
            ->where('name', 'not like', '%منزل%')
            ->where('name', 'not like', '%مع الجلسه%')
            ->orderByRaw('CASE WHEN LENGTH(code) <= 3 THEN 0 ELSE 1 END')
            ->orderBy('id')
            ->first();

        return $candidate?->price_piasters;
    }
}
