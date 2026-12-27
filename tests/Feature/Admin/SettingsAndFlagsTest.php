<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Admin\Services\FeatureFlagService;
use App\Domain\Admin\Services\SettingsService;
use App\Domain\Auth\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsAndFlagsTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Admin $moderator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->superAdmin = Admin::query()->create([
            'name' => 'Super',
            'email' => 'super@example.com',
            'password' => 'password123',
            'role' => AdminRole::SuperAdmin,
            'is_active' => true,
        ]);

        $this->moderator = Admin::query()->create([
            'name' => 'Moderator',
            'email' => 'mod@example.com',
            'password' => 'password123',
            'role' => AdminRole::Moderator,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'images_min' => 4,
            'images_max' => 12,
            'image_max_mb' => 8,
            'listing_ttl_days' => 20,
            'otp_ttl_seconds' => 240,
            'otp_max_attempts' => 3,
            'otp_cooldown_seconds' => 45,
            'otp_hourly_limit' => 4,
            'otp_daily_limit' => 8,
            'contact_reveal_daily_limit' => 25,
            'report_daily_limit' => 9,
            'report_auto_hide_threshold' => 2,
            'delete_otp_hourly_limit' => 3,
            'sms_rejection_enabled' => 0,
        ], $overrides);
    }

    public function test_moderator_can_read_settings_but_cannot_update_them(): void
    {
        $before = app(SettingsService::class)->int('images_min');

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/settings')
            ->assertOk()
            ->assertSee('وضع القراءة فقط')
            ->assertSee('المراجعة اليدوية للإعلانات إلزامية');

        $this->actingAs($this->moderator, 'admin')
            ->put('/admin/settings', $this->payload())
            ->assertForbidden();

        $this->assertSame($before, app(SettingsService::class)->int('images_min'));
        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'setting.updated']);
    }

    public function test_super_admin_updates_all_limits_including_otp_max_attempts_and_cache_is_flushed(): void
    {
        $service = app(SettingsService::class);
        $service->all();

        $this->actingAs($this->superAdmin, 'admin')
            ->put('/admin/settings', $this->payload())
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $service->all();

        $this->assertSame(4, (int) $fresh['images_min']);
        $this->assertSame(12, (int) $fresh['images_max']);
        $this->assertSame(240, (int) $fresh['otp_ttl_seconds']);
        $this->assertSame(3, (int) $fresh['otp_max_attempts']);
        $this->assertSame(20, (int) $fresh['listing_ttl_days']);
        $this->assertSame(25, (int) $fresh['contact_reveal_daily_limit']);
        $this->assertSame(9, (int) $fresh['report_daily_limit']);
        $this->assertSame(2, (int) $fresh['report_auto_hide_threshold']);
        $this->assertFalse($service->bool('sms_rejection_enabled'));
        $this->assertDatabaseHas('settings', ['key' => 'otp_max_attempts']);

        $log = AdminAuditLog::query()->where('action', 'setting.updated')->latest('id')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->admin_id);
        $this->assertSame(5, $log->before['otp_max_attempts']);
        $this->assertSame(3, $log->after['otp_max_attempts']);
        $this->assertArrayHasKey('images_min', $log->after);
    }

    public function test_settings_validation_rejects_inconsistent_and_out_of_range_limits(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $this->from('/admin/settings')
            ->put('/admin/settings', $this->payload(['images_min' => 13, 'images_max' => 12]))
            ->assertSessionHasErrors('images_min');

        $this->from('/admin/settings')
            ->put('/admin/settings', $this->payload(['report_auto_hide_threshold' => 10, 'report_daily_limit' => 9]))
            ->assertSessionHasErrors('report_auto_hide_threshold');

        $this->from('/admin/settings')
            ->put('/admin/settings', $this->payload(['otp_hourly_limit' => 9, 'otp_daily_limit' => 8]))
            ->assertSessionHasErrors('otp_hourly_limit');

        $this->from('/admin/settings')
            ->put('/admin/settings', $this->payload(['otp_max_attempts' => 0]))
            ->assertSessionHasErrors('otp_max_attempts');

        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'setting.updated']);
    }

    public function test_feature_flags_are_super_admin_only_and_show_phase_two_notice(): void
    {
        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/feature-flags')
            ->assertForbidden();

        $this->actingAs($this->moderator, 'admin')
            ->put('/admin/feature-flags/push_notifications_enabled', ['is_enabled' => 0])
            ->assertForbidden();

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/feature-flags')
            ->assertOk()
            ->assertSee('spare_parts_enabled')
            ->assertSee('المرحلة 2 — غير متاحة');
    }

    public function test_super_admin_toggles_flag_with_cache_flush_and_audit(): void
    {
        $service = app(FeatureFlagService::class);
        $this->assertTrue($service->enabled('push_notifications_enabled'));

        $this->actingAs($this->superAdmin, 'admin')
            ->put('/admin/feature-flags/push_notifications_enabled', ['is_enabled' => 0])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFalse($service->enabled('push_notifications_enabled'));

        $log = AdminAuditLog::query()->where('action', 'feature_flag.updated')->latest('id')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->admin_id);
        $this->assertSame(['is_enabled' => true], $log->before);
        $this->assertSame(['is_enabled' => false], $log->after);

        $this->actingAs($this->superAdmin, 'admin')
            ->put('/admin/feature-flags/unknown_flag', ['is_enabled' => 1])
            ->assertNotFound();
    }
}
