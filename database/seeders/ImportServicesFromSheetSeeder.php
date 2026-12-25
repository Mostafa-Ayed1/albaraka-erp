<?php

namespace Database\Seeders;

use App\Enums\ServiceType;
use App\Models\Service;
use App\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ImportServicesFromSheetSeeder extends Seeder
{
    /**
     * Exact mapping from Excel "التخصص" column to local specialties table names / slugs.
     *
     * @var array<string, array{name: string, slug: string, commission: int}>
     */
    private const SPECIALTY_MAP = [
        'خدمات عامه' => ['name' => 'خدمات عامة', 'slug' => 'khdmat-aaam', 'commission' => 45],
        'أنف وأذن وحنجرة' => ['name' => 'أنف وأذن وحنجرة', 'slug' => 'anf-oathn-ohngr', 'commission' => 45],
        'أسنان' => ['name' => 'الأسنان وتجميل الأسنان', 'slug' => 'dentistry', 'commission' => 45],
        'باطنة' => ['name' => 'الباطنة والجهاز الهضمي', 'slug' => 'internal-medicine', 'commission' => 50],
        'جلدية' => ['name' => 'الجلدية والتجميل', 'slug' => 'dermatology', 'commission' => 45],
        'رمد' => ['name' => 'رمد', 'slug' => 'rmd', 'commission' => 45],
        'الطوارئ' => ['name' => 'الطوارئ', 'slug' => 'emergency', 'commission' => 45],
        'عظام' => ['name' => 'العظام والمفاصل', 'slug' => 'orthopedics', 'commission' => 45],
        'مسالك بولية' => ['name' => 'مسالك بولية', 'slug' => 'msalk-boly', 'commission' => 45],
        'نساء وتوليد' => ['name' => 'النساء والتوليد', 'slug' => 'obgyn', 'commission' => 45],
        'أشعة' => ['name' => 'أشعة', 'slug' => 'ashaa', 'commission' => 25],
        'علاج طبيعي' => ['name' => 'علاج طبيعي', 'slug' => 'aalag-tbyaay', 'commission' => 45],
        'مخ وأعصاب' => ['name' => 'مخ وأعصاب', 'slug' => 'mkh-oaaasab', 'commission' => 45],
        'معمل' => ['name' => 'معمل', 'slug' => 'maaml', 'commission' => 25],
    ];

    /**
     * All 84 standalone named services from services_master.xlsx [code, name, sheet_specialty, price_egp].
     *
     * @var array<int, array{0: string, 1: string, 2: string, 3: int}>
     */
    private const NAMED_SERVICES = [
        ['95123', '10 جنيه مستلزمات', 'خدمات عامه', 10],
        ['6', 'استشاره أنف واذن وحنجره', 'أنف وأذن وحنجرة', 20],
        ['18', 'استشاره اسنان', 'أسنان', 20],
        ['8', 'استشاره باطنه', 'باطنة', 20],
        ['12', 'استشاره جلديه', 'جلدية', 20],
        ['10', 'استشاره رمد', 'رمد', 20],
        ['16', 'استشاره طوارئ', 'الطوارئ', 20],
        ['14', 'استشاره عظام', 'عظام', 20],
        ['2', 'استشاره مسالك بوليه', 'مسالك بولية', 50],
        ['4', 'استشاره نسا وتوليد', 'نساء وتوليد', 50],
        ['456540456645', 'اشاع ( 250 )', 'أشعة', 250],
        ['145406', 'اشاع ( 300 )', 'أشعة', 300],
        ['453085607', 'اشاع ( 350 )', 'أشعة', 350],
        ['4504520', 'اشاع تلت اوجه', 'أشعة', 200],
        ['254454111', 'اشاعه ( 400 )', 'أشعة', 400],
        ['25445411', 'اشاعه وجه واحد', 'أشعة', 100],
        ['4560543', 'اشاعه وجهين', 'أشعة', 150],
        ['61', 'التركيبة المتحركة الفكين', 'أسنان', 7000],
        ['47', 'الحشو الاطفالي', 'أسنان', 400],
        ['50', 'الحشو التجميلي للاسنان الامامية', 'أسنان', 1000],
        ['49', 'الحشو الليزر', 'أسنان', 800],
        ['46', 'الخلع الاطفالي', 'أسنان', 400],
        ['43', 'الخلع العادي للكبار', 'أسنان', 500],
        ['59', 'الطربوش البورسلين', 'أسنان', 1200],
        ['60', 'الطربوش البورسلين (معمل)', 'أسنان', 250],
        ['57', 'الطربوش الزيركون', 'أسنان', 2200],
        ['58', 'الطربوش الزيركون (معمل)', 'أسنان', 450],
        ['36', 'الغرزه  من 1 إلي اكثر من 10', 'الطوارئ', 50],
        ['35', 'الغرزه 1 : 10', 'الطوارئ', 75],
        ['34', 'الغرزه 1 : 4', 'الطوارئ', 100],
        ['3456531', 'الكشف مع الجلسه', 'علاج طبيعي', 250],
        ['42', 'تعليق محلول حديد (تمريض)', 'الطوارئ', 260],
        ['41', 'تعليق محلول حديد (دكتور)', 'الطوارئ', 260],
        ['40', 'تعليق محلول عادي (تمريض)', 'الطوارئ', 100],
        ['39', 'تعليق محلول عادي (دكتور)', 'الطوارئ', 100],
        ['33444333', 'تقرير طبي', 'عظام', 20],
        ['464766456', 'تقرير طبي', 'عظام', 260],
        ['53', 'تنظيف الجير', 'أسنان', 300],
        ['56', 'تنظيف جرح او تنظيف جيب', 'أسنان', 300],
        ['####', 'جراحه 70', 'خدمات عامه', 70],
        ['951233', 'جراحه 70', 'الطوارئ', 70],
        ['54', 'جلسة تلميع', 'أسنان', 300],
        ['55', 'جلسة تنظيف + جلسة تلميع', 'أسنان', 500],
        ['213123', 'جلسه علاح طبيعي', 'علاج طبيعي', 150],
        ['51', 'حشو العصب + حشو الليزر للاسنان الامامية', 'أسنان', 1800],
        ['52', 'حشو العصب + حشو الليزر للاضراس', 'أسنان', 2500],
        ['48', 'حشو الليزر الاطفالي للاسنان اللبنية', 'أسنان', 600],
        ['000000', 'خدمه طاريه', 'خدمات عامه', 1],
        ['45', 'خلع جراحي', 'أسنان', 1200],
        ['44', 'خلع ضرس العقل', 'أسنان', 900],
        ['38', 'خياطه شريان أو وريد', 'الطوارئ', 1000],
        ['37', 'خياطه وتر', 'الطوارئ', 2500],
        ['12355', 'رسم قلب', 'خدمات عامه', 120],
        ['21145111', 'عرض الجلستين', 'علاج طبيعي', 250],
        ['SUR-141', 'غيار 30', 'الطوارئ', 30],
        ['SUR-142', 'غيار 40', 'الطوارئ', 40],
        ['28', 'غيار صغير', 'الطوارئ', 100],
        ['30', 'غيار صغير (تمريض)', 'الطوارئ', 50],
        ['26', 'غيار كبير أو قدم سكري', 'الطوارئ', 200],
        ['24', 'فتح خراج صغير', 'الطوارئ', 500],
        ['20', 'فتح خراج كبير', 'الطوارئ', 1500],
        ['22', 'فتح خراج متوسط', 'الطوارئ', 1000],
        ['31', 'فك غرز', 'الطوارئ', 100],
        ['33', 'فك غرز (تمريض)', 'الطوارئ', 60],
        ['892922228', 'كشف', 'خدمات عامه', 200],
        ['2544541', 'كشف', 'مخ وأعصاب', 300],
        ['5', 'كشف أنف واذن وحنجره', 'أنف وأذن وحنجرة', 180],
        ['17', 'كشف اسنان', 'أسنان', 70],
        ['7', 'كشف باطنه', 'باطنة', 180],
        ['11', 'كشف جلديه', 'جلدية', 180],
        ['9', 'كشف رمد', 'رمد', 180],
        ['15', 'كشف طوارئ', 'الطوارئ', 150],
        ['13', 'كشف عظام', 'عظام', 210],
        ['98989', 'كشف عظام', 'عظام', 180],
        ['19', 'كشف علاج طبيعي', 'علاج طبيعي', 130],
        ['1', 'كشف مسالك بوليه', 'مسالك بولية', 210],
        ['5151', 'كشف منزلى (طوارئ)', 'الطوارئ', 500],
        ['3', 'كشف نسا وتوليد', 'نساء وتوليد', 210],
        ['29', 'مستلزمات غيار صغير', 'الطوارئ', 30],
        ['27', 'مستلزمات غيار كبير أو قدم سكري', 'الطوارئ', 50],
        ['25', 'مستلزمات فتح خراج صغير', 'الطوارئ', 100],
        ['21', 'مستلزمات فتح خراج كبير', 'الطوارئ', 300],
        ['23', 'مستلزمات فتح خراج متوسط', 'الطوارئ', 200],
        ['32', 'مستلزمات فك غرز', 'الطوارئ', 40],
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $specialtyIds = $this->resolveSpecialtyIds();
            $rows = $this->buildAllRows($specialtyIds);

            $existing = Service::withTrashed()
                ->whereNotNull('code')
                ->whereNotNull('specialty_id')
                ->get(['id', 'code', 'specialty_id'])
                ->mapWithKeys(fn (Service $s): array => ["{$s->code}|{$s->specialty_id}" => $s->id])
                ->all();

            $now = now();
            $toInsert = [];

            foreach ($rows as $row) {
                $key = "{$row['code']}|{$row['specialty_id']}";
                if (isset($existing[$key])) {
                    Service::withTrashed()
                        ->whereKey($existing[$key])
                        ->update([
                            'name' => $row['name'],
                            'price_piasters' => $row['price_piasters'],
                            'is_general' => $row['is_general'],
                            'is_active' => true,
                            'deleted_at' => null,
                            'updated_at' => $now,
                        ]);
                } else {
                    $toInsert[] = $row + [
                        'details' => null,
                        'tests_count' => null,
                        'orig_price_piasters' => 0,
                        'fasting_hours' => 0,
                        'sample_type' => '—',
                        'turnaround' => 'نفس اليوم',
                        'is_featured' => false,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }

            foreach (array_chunk($toInsert, 300) as $chunk) {
                DB::table('services')->insert($chunk);
            }
        });
    }

    /**
     * @return array<string, int>
     */
    private function resolveSpecialtyIds(): array
    {
        $all = Specialty::withTrashed()->get();
        $ids = [];

        foreach (self::SPECIALTY_MAP as $sheetName => $meta) {
            $match = $all->first(fn (Specialty $s): bool => $s->slug === $meta['slug'] || $s->name === $meta['name'] || $s->name === $sheetName);

            if ($match) {
                if ($match->trashed()) {
                    $match->restore();
                }
                $ids[$sheetName] = $match->id;
            } else {
                $created = Specialty::query()->create([
                    'name' => $meta['name'],
                    'slug' => $meta['slug'],
                    'default_commission_percent' => $meta['commission'],
                    'is_active' => true,
                ]);
                $ids[$sheetName] = $created->id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $specialtyIds
     * @return array<int, array<string, mixed>>
     */
    private function buildAllRows(array $specialtyIds): array
    {
        $rows = [];

        $makeRow = function (string $code, string $name, string $sheetSpec, int $priceEgp) use ($specialtyIds): array {
            return [
                'code' => $code,
                'type' => ServiceType::Clinic->value,
                'specialty_id' => $specialtyIds[$sheetSpec],
                'name' => $name,
                'price_piasters' => $priceEgp * 100,
                'is_general' => $sheetSpec === 'خدمات عامه',
            ];
        };

        foreach (self::NAMED_SERVICES as [$code, $name, $sheetSpec, $priceEgp]) {
            $rows[] = $makeRow($code, $name, $sheetSpec, $priceEgp);
        }

        // Home visits: home-10 .. home-28 (600 .. 1500 EGP, step 50) -> خدمات عامة
        for ($i = 10; $i <= 28; $i++) {
            $price = ($i * 50) + 100;
            $rows[] = $makeRow("home-{$i}", "كشف منزلى (عام) {$price}", 'خدمات عامه', $price);
        }

        // Surgeries: SUR-001 .. SUR-140 (50 .. 7000 EGP, step 50) -> الطوارئ
        for ($i = 1; $i <= 140; $i++) {
            $code = sprintf('SUR-%03d', $i);
            $rows[] = $makeRow($code, "جراحه {$i}", 'الطوارئ', $i * 50);
        }

        // Emergency supplies: er-1 .. er-640 (10 .. 6400 EGP, step 10) -> الطوارئ
        for ($i = 1; $i <= 640; $i++) {
            $rows[] = $makeRow("er-{$i}", "مستلزمات طوارئ {$i}", 'الطوارئ', $i * 10);
        }

        // Lab tiers: LAB-1001 .. LAB-1998 (30 .. 10000 EGP, step 10) -> معمل
        for ($i = 1; $i <= 998; $i++) {
            $code = 'LAB-' . (1000 + $i);
            $rows[] = $makeRow($code, "معمل {$i}", 'معمل', 20 + ($i * 10));
        }

        return $rows;
    }
}
