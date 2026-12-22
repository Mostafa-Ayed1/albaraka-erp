<?php

namespace Database\Seeders;

use App\Enums\ServiceType;
use App\Models\Doctor;
use App\Models\NewsPost;
use App\Models\Service;
use App\Models\Specialty;
use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $specialties = [
            ['name' => 'الباطنة والجهاز الهضمي', 'slug' => 'internal-medicine', 'icon' => 'stethoscope', 'description' => 'تشخيص وعلاج أمراض الباطنة والجهاز الهضمي والكبد (بيانات تجريبية).', 'sort_order' => 1],
            ['name' => 'طب الأطفال وحديثي الولادة', 'slug' => 'pediatrics', 'icon' => 'child_care', 'description' => 'متابعة نمو الأطفال والتطعيمات وعلاج أمراض الطفولة (بيانات تجريبية).', 'sort_order' => 2],
            ['name' => 'النساء والتوليد', 'slug' => 'obgyn', 'icon' => 'pregnant_woman', 'description' => 'متابعة الحمل والولادة وصحة المرأة (بيانات تجريبية).', 'sort_order' => 3],
            ['name' => 'العظام والمفاصل', 'slug' => 'orthopedics', 'icon' => 'orthopedics', 'description' => 'علاج آلام المفاصل والعمود الفقري وإصابات الملاعب (بيانات تجريبية).', 'sort_order' => 4],
            ['name' => 'الأسنان وتجميل الأسنان', 'slug' => 'dentistry', 'icon' => 'dentistry', 'description' => 'حشو وعلاج الجذور وتنظيف وتجميل الأسنان (بيانات تجريبية).', 'default_commission_percent' => 50, 'sort_order' => 5],
            ['name' => 'الجلدية والتجميل', 'slug' => 'dermatology', 'icon' => 'dermatology', 'description' => 'علاج الأمراض الجلدية والشعر والعناية بالبشرة (بيانات تجريبية).', 'sort_order' => 6],
            ['name' => 'الطوارئ', 'slug' => 'emergency', 'icon' => 'emergency', 'description' => 'استقبال حالات الطوارئ والغيارات والإسعافات الأولية على مدار الساعة (بيانات تجريبية).', 'default_commission_percent' => 50, 'sort_order' => 7],
        ];

        $specialtyModels = [];
        foreach ($specialties as $data) {
            $specialtyModels[$data['slug']] = Specialty::query()->firstOrCreate(
                ['slug' => $data['slug']],
                array_merge($data, ['is_active' => true]),
            );
        }

        $doctors = [
            [
                'specialty_slug' => 'internal-medicine',
                'name' => 'د. أحمد محمود (تجريبي)',
                'slug' => 'dr-ahmed-mahmoud-demo',
                'title' => 'استشاري الباطنة والجهاز الهضمي',
                'bio' => 'طبيب تجريبي للعرض المحلي فقط — خبرة في تشخيص وعلاج أمراض الباطنة والسكر والضغط.',
                'fee_piasters' => 35000,
                'weekdays' => [0, 2, 4], // السبت، الإثنين، الأربعاء
            ],
            [
                'specialty_slug' => 'pediatrics',
                'name' => 'د. سارة حسن (تجريبي)',
                'slug' => 'dr-sara-hassan-demo',
                'title' => 'أخصائية طب الأطفال وحديثي الولادة',
                'bio' => 'طبيبة تجريبية للعرض المحلي فقط — متابعة الأطفال وحديثي الولادة.',
                'fee_piasters' => 30000,
                'weekdays' => [1, 3, 5], // الأحد، الثلاثاء، الخميس
            ],
            [
                'specialty_slug' => 'orthopedics',
                'name' => 'د. كريم عبد الله (تجريبي)',
                'slug' => 'dr-karim-abdallah-demo',
                'title' => 'استشاري جراحة العظام والمفاصل',
                'bio' => 'طبيب تجريبي للعرض المحلي فقط — علاج خشونة المفاصل وآلام العمود الفقري.',
                'fee_piasters' => 40000,
                'weekdays' => [0, 1, 3, 5],
            ],
            [
                'specialty_slug' => 'dentistry',
                'name' => 'د. منى علي (تجريبي)',
                'slug' => 'dr-mona-ali-demo',
                'title' => 'أخصائية طب وجراحة الأسنان',
                'bio' => 'طبيبة تجريبية للعرض المحلي فقط — علاج الجذور والحشوات التجميلية.',
                'fee_piasters' => 25000,
                'weekdays' => [0, 2, 4, 5],
            ],
        ];

        foreach ($doctors as $docData) {
            $weekdays = $docData['weekdays'];
            $specialty = $specialtyModels[$docData['specialty_slug']];

            $doctor = Doctor::query()->firstOrCreate(
                ['slug' => $docData['slug']],
                [
                    'specialty_id' => $specialty->id,
                    'name' => $docData['name'],
                    'title' => $docData['title'],
                    'bio' => $docData['bio'],
                    'fee_piasters' => $docData['fee_piasters'],
                    'commission_percent' => null,
                    'is_available' => true,
                ],
            );

            if ($doctor->schedules()->count() === 0) {
                foreach ($weekdays as $day) {
                    $doctor->schedules()->create([
                        'weekday' => $day,
                        'start_time' => '17:00',
                        'end_time' => '21:00',
                        'slot_minutes' => 30,
                    ]);
                }
            }
        }

        $services = [
            [
                'type' => ServiceType::Package,
                'name' => 'باقة الفحص الشامل (تجريبي)',
                'details' => 'صورة دم كاملة، وظائف كبد وكلى، سكر صائم، دهون ثلاثية وكوليسترول.',
                'tests_count' => 8,
                'orig_price_piasters' => 120000,
                'price_piasters' => 95000,
                'fasting_hours' => 10,
                'sample_type' => 'دم',
                'turnaround' => 'نفس اليوم',
                'is_featured' => true,
            ],
            [
                'type' => ServiceType::Package,
                'name' => 'باقة متابعة السكر والضغط (تجريبي)',
                'details' => 'سكر تراكمي، سكر صائم، وظائف كلى، تحليل بول، دهون كاملة.',
                'tests_count' => 5,
                'orig_price_piasters' => 80000,
                'price_piasters' => 65000,
                'fasting_hours' => 8,
                'sample_type' => 'دم وبول',
                'turnaround' => 'نفس اليوم',
                'is_featured' => true,
            ],
            [
                'type' => ServiceType::Lab,
                'name' => 'صورة دم كاملة CBC (تجريبي)',
                'details' => 'فحص شامل لكرات الدم الحمراء والبيضاء والصفائح الدموية.',
                'tests_count' => 1,
                'orig_price_piasters' => 0,
                'price_piasters' => 18000,
                'fasting_hours' => 0,
                'sample_type' => 'دم',
                'turnaround' => '4 ساعات',
                'is_featured' => false,
            ],
            [
                'type' => ServiceType::Lab,
                'name' => 'سكر تراكمي HbA1c (تجريبي)',
                'details' => 'قياس متوسط السكر في الدم خلال آخر 3 أشهر.',
                'tests_count' => 1,
                'orig_price_piasters' => 0,
                'price_piasters' => 22000,
                'fasting_hours' => 0,
                'sample_type' => 'دم',
                'turnaround' => 'نفس اليوم',
                'is_featured' => false,
            ],
        ];

        foreach ($services as $service) {
            Service::query()->firstOrCreate(
                ['name' => $service['name']],
                array_merge($service, ['is_active' => true]),
            );
        }

        NewsPost::query()->firstOrCreate(
            ['slug' => 'online-booking-launch-demo'],
            [
                'category' => 'إعلان',
                'title' => 'تفعيل نظام الحجز الإلكتروني بمركز البركة الطبي (تجريبي)',
                'excerpt' => 'أصبح بإمكانكم الآن حجز مواعيد العيادات والمعمل والسحب المنزلي إلكترونياً بسهولة.',
                'body' => 'تم تفعيل خدمة الحجز الإلكتروني لتقليل وقت الانتظار وتنظيم المواعيد بدقة. بيانات هذا المقال تجريبية للبيئة المحلية فقط.',
                'published_at' => now()->toDateString(),
                'is_published' => true,
            ],
        );
    }
}
