<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Analytics\Models\AnalyticsEvent;
use App\Domain\Auth\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_renders_arabic_event_labels_and_charts(): void
    {
        $admin = Admin::query()->create([
            'name' => 'Super',
            'email' => 'super@example.com',
            'password' => 'password123',
            'role' => AdminRole::SuperAdmin,
            'is_active' => true,
        ]);

        foreach (['user_logged_out', 'listing_sold', 'listing_report_submitted'] as $eventName) {
            AnalyticsEvent::query()->create([
                'event_name' => $eventName,
                'occurred_at' => now(),
            ]);
        }

        $this->actingAs($admin, 'admin')
            ->get('/admin')
            ->assertOk()
            ->assertSee('تسجيل خروج المستخدم')
            ->assertSee('بيع الإعلان')
            ->assertSee('إرسال بلاغ عن إعلان')
            ->assertDontSee('user_logged_out')
            ->assertDontSee('listing_sold')
            ->assertDontSee('listing_report_submitted')
            ->assertSee('id="activity-chart"', false)
            ->assertSee('id="status-chart"', false)
            ->assertSee('نشاط الإعلانات')
            ->assertSee('توزيع حالات الإعلانات')
            ->assertViewHas('activityChart', fn (array $chart): bool => count($chart) === 7)
            ->assertViewHas('statusDistribution', fn (array $distribution): bool => count($distribution) === 5);
    }
}
