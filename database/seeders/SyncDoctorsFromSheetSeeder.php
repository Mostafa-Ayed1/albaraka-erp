<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SyncDoctorsFromSheetSeeder extends Seeder
{
    /**
     * Normalized matching rules between sheet specialty labels and existing DB specialties.
     *
     * @var array<string, array<int, string>>
     */
    private const SPECIALTY_ALIASES = [
        'نساء وتوليد' => ['النساء والتوليد', 'نساء وتوليد'],
        'علاج طبيعي' => ['علاج طبيعي', 'العلاج الطبيعي'],
        'رمد' => ['رمد', 'الرمد', 'عيون'],
        'اشعه' => ['اشعة', 'الاشعة', 'اشعه'],
        'جلديه' => ['الجلدية والتجميل', 'جلدية', 'الجلدية'],
        'الطوارئ' => ['الطوارئ', 'طوارئ'],
        'مخ واعصاب' => ['مخ واعصاب', 'المخ والاعصاب'],
        'عظام' => ['العظام والمفاصل', 'عظام', 'العظام'],
        'خدمات عامه' => ['خدمات عامة', 'خدمات عامه', 'الخدمات العامة'],
        'معمل' => ['معمل', 'المعمل', 'تحاليل'],
        'اسنان' => ['الأسنان وتجميل الأسنان', 'اسنان', 'الاسنان'],
        'باطنه' => ['الباطنة والجهاز الهضمي', 'باطنة', 'الباطنة'],
        'انف واذن وحنجره' => ['انف واذن وحنجرة', 'انف واذن وحنجره', 'الأنف والأذن والحنجرة'],
        'مسالك بوليه' => ['مسالك بولية', 'مسالك بوليه', 'المسالك البولية'],
    ];

    /**
     * @var array<int, array{name: string, specialty: string}>
     */
    private const SHEET_DOCTORS = [
        ['name' => 'معتز محمد', 'specialty' => 'نساء وتوليد'],
        ['name' => 'سهام نادي', 'specialty' => 'نساء وتوليد'],
        ['name' => 'اسلام عبد التواب', 'specialty' => 'علاج طبيعي'],
        ['name' => 'محمد المفتي', 'specialty' => 'رمد'],
        ['name' => 'د / عصام', 'specialty' => 'أشعة'],
        ['name' => 'حنان عبده', 'specialty' => 'جلدية'],
        ['name' => 'ياسمين', 'specialty' => 'الطوارئ'],
        ['name' => 'ابتسام', 'specialty' => 'الطوارئ'],
        ['name' => 'فاطمه', 'specialty' => 'الطوارئ'],
        ['name' => 'محمود فهمي', 'specialty' => 'الطوارئ'],
        ['name' => 'شيماء', 'specialty' => 'الطوارئ'],
        ['name' => 'حنان', 'specialty' => 'الطوارئ'],
        // Row 18 (ID 36) had name "0" — skipped as invalid placeholder.
        ['name' => 'احمد صقاره', 'specialty' => 'مخ وأعصاب'],
        ['name' => 'حسام', 'specialty' => 'عظام'],
        ['name' => 'حنين', 'specialty' => 'الطوارئ'],
        ['name' => 'اسامه', 'specialty' => 'الطوارئ'],
        ['name' => 'سارة', 'specialty' => 'جلدية'],
        ['name' => 'ايات', 'specialty' => 'الطوارئ'],
        ['name' => 'ملك', 'specialty' => 'الطوارئ'],
        ['name' => 'هدي', 'specialty' => 'الطوارئ'],
        ['name' => 'عزيزه', 'specialty' => 'الطوارئ'],
        ['name' => 'محمد', 'specialty' => 'الطوارئ'],
        ['name' => 'مؤمن', 'specialty' => 'الطوارئ'],
        ['name' => 'محمد فهمي', 'specialty' => 'الطوارئ'],
        ['name' => 'خديجة', 'specialty' => 'الطوارئ'],
        ['name' => 'شهد', 'specialty' => 'الطوارئ'],
        ['name' => 'ليلى', 'specialty' => 'الطوارئ'],
        ['name' => 'سهي', 'specialty' => 'الطوارئ'],
        ['name' => 'منه', 'specialty' => 'الطوارئ'],
        ['name' => 'مروة', 'specialty' => 'الطوارئ'],
        ['name' => 'وئام', 'specialty' => 'الطوارئ'],
        ['name' => 'مروه', 'specialty' => 'خدمات عامة'],
        ['name' => 'محمد جمال', 'specialty' => 'معمل'],
        ['name' => 'زينب', 'specialty' => 'علاج طبيعي'],
        ['name' => 'محمد هشام', 'specialty' => 'أسنان'],
        ['name' => 'بيشوي ناصر', 'specialty' => 'أسنان'],
        ['name' => 'احمد اشرف', 'specialty' => 'أسنان'],
        ['name' => 'السيد لاشين (الطوارئ)', 'specialty' => 'الطوارئ'],
        ['name' => 'السيد لاشين (عظام)', 'specialty' => 'عظام'],
        ['name' => 'ابراهيم الليثي', 'specialty' => 'عظام'],
        ['name' => 'رشا', 'specialty' => 'جلدية'],
        ['name' => 'عبدالله', 'specialty' => 'رمد'],
        ['name' => 'احمد عاصى', 'specialty' => 'رمد'],
        ['name' => 'حسين يوسف', 'specialty' => 'باطنة'],
        ['name' => 'يحيى منصور', 'specialty' => 'أنف وأذن وحنجرة'],
        ['name' => 'أيه فتحى', 'specialty' => 'نساء وتوليد'],
        ['name' => 'منذر الطائى', 'specialty' => 'مسالك بولية'],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $specialtyMap = $this->ensureSpecialties();

            // Remove all existing doctors before importing the sheet roster
            Doctor::withTrashed()->get()->each(fn (Doctor $doc) => $doc->forceDelete());

            foreach (self::SHEET_DOCTORS as $row) {
                $key = $this->normalizeArabic($row['specialty']);
                $specialty = $specialtyMap[$key];

                $doctor = Doctor::query()->create([
                    'specialty_id' => $specialty->id,
                    'name' => trim($row['name']),
                    'title' => null,
                    'fee_piasters' => 0,
                    'commission_percent' => null,
                    'is_available' => true,
                ]);

                $schedules = [];
                for ($day = 0; $day <= 6; $day++) {
                    $schedules[] = [
                        'weekday' => $day,
                        'start_time' => '00:00',
                        'end_time' => '23:59',
                        'slot_minutes' => 5,
                    ];
                }
                $doctor->schedules()->createMany($schedules);
            }
        });
    }

    /**
     * @return array<string, Specialty> Keyed by normalized specialty name
     */
    private function ensureSpecialties(): array
    {
        $existing = Specialty::withTrashed()->get();
        $map = [];

        foreach ($existing as $spec) {
            if ($spec->trashed()) {
                $spec->restore();
            }
            $spec->update([
                'is_active' => true,
                'default_commission_percent' => $this->resolveCommissionPercent($spec->name, $spec->slug),
            ]);
            $map[$this->normalizeArabic($spec->name)] = $spec;
        }

        $targetSpecialties = collect(self::SHEET_DOCTORS)
            ->pluck('specialty')
            ->unique()
            ->values();

        foreach ($targetSpecialties as $label) {
            $norm = $this->normalizeArabic($label);
            if (isset($map[$norm])) {
                continue;
            }

            $matched = $this->findByAlias($norm, $map);
            if ($matched !== null) {
                $map[$norm] = $matched;

                continue;
            }

            $created = Specialty::query()->create([
                'name' => $label,
                'default_commission_percent' => $this->resolveCommissionPercent($label),
                'is_active' => true,
            ]);

            $map[$norm] = $created;
        }

        return $map;
    }

    private function resolveCommissionPercent(string $name, ?string $slug = null): int
    {
        $norm = $this->normalizeArabic($name);

        if ($slug === 'internal-medicine' || str_contains($norm, 'باطن')) {
            return 50;
        }

        if (str_contains($norm, 'معمل') || str_contains($norm, 'اشع')) {
            return 25;
        }

        return 45;
    }

    /**
     * @param  array<string, Specialty>  $map
     */
    private function findByAlias(string $norm, array $map): ?Specialty
    {
        $aliases = self::SPECIALTY_ALIASES[$norm] ?? [$norm];
        foreach ($aliases as $alias) {
            $aliasNorm = $this->normalizeArabic($alias);
            if (isset($map[$aliasNorm])) {
                return $map[$aliasNorm];
            }
        }

        return null;
    }

    private function normalizeArabic(string $text): string
    {
        $clean = trim($text);
        $clean = str_replace(['أ', 'إ', 'آ'], 'ا', $clean);
        $clean = str_replace(['ة'], 'ه', $clean);
        $clean = str_replace(['ى'], 'ي', $clean);
        $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;

        return mb_strtolower($clean);
    }
}
