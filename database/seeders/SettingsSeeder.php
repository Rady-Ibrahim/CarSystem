<?php

namespace Database\Seeders;

use App\Domain\Admin\Services\FeatureFlagService;
use App\Domain\Admin\Services\SettingsService;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = app(SettingsService::class);

        $items = [
            ['images_min', 5, 'media', 'الحد الأدنى لعدد الصور عند إرسال الإعلان'],
            ['images_max', 15, 'media', 'الحد الأقصى لعدد الصور لكل إعلان'],
            ['image_max_mb', 10, 'media', 'أقصى حجم للصورة بالميجابايت'],
            ['listing_ttl_days', 30, 'listings', 'مدة صلاحية الإعلان المنشور بالأيام'],
            ['otp_ttl_seconds', 300, 'otp', 'مدة صلاحية رمز التحقق بالثواني'],
            ['otp_max_attempts', 5, 'otp', 'الحد الأقصى لمحاولات التحقق الخاطئة للرمز'],
            ['otp_cooldown_seconds', 60, 'otp', 'فترة الانتظار بين طلبات الرمز'],
            ['otp_hourly_limit', 5, 'otp', 'حد طلبات الرمز في الساعة للهاتف'],
            ['otp_daily_limit', 10, 'otp', 'حد طلبات الرمز اليومي للهاتف'],
            ['contact_reveal_daily_limit', 30, 'engagement', 'الحد اليومي لكشف أرقام البائعين'],
            ['report_daily_limit', 10, 'engagement', 'الحد اليومي لإرسال البلاغات'],
            ['report_auto_hide_threshold', 3, 'engagement', 'عدد البلاغات للإخفاء التلقائي'],
            ['delete_otp_hourly_limit', 3, 'account', 'حد طلبات رمز حذف الحساب في الساعة'],
            ['sms_rejection_enabled', true, 'notifications', 'إرسال SMS عند رفض الإعلان'],
        ];

        foreach ($items as [$key, $value, $group, $description]) {
            $settings->set($key, $value, null, $group, $description);
        }

        $flags = app(FeatureFlagService::class);
        $flags->set('spare_parts_enabled', false, null, 'المرحلة 2 — غير متاحة');
        $flags->set('push_notifications_enabled', true, null, 'إشعارات التطبيق الفورية');
    }
}
