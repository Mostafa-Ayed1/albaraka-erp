<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            'topbar_visible' => '0',
            'topbar_message' => '',
            'phone_booking' => '',
            'phone_whatsapp' => '',
            'payment_transfer_phone' => '',
            'email' => '',
            'address' => '',
            'working_hours' => '',
            'map_url' => '',
            'home_visit_fee_piasters' => '0',
            'pending_hold_hours' => '12',
            'booking_max_days_ahead' => '30',
            'booking_lead_minutes' => '60',
            'max_active_pending_per_phone' => '2',
            'public_schedule_visible' => '1',
            'public_schedule_title' => 'جدول مواعيد الأطباء اليومي',
            'public_schedule_subtitle' => 'اختر اليوم لمعرفة مواعيد تواجد الأطباء المتاحة والحجز المباشر برقم الدور',
        ];

        foreach ($defaults as $key => $value) {
            Setting::query()->firstOrCreate(
                ['key' => $key],
                ['value' => $value],
            );
        }
    }
}
