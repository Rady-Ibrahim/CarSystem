<?php

namespace Tests\Feature\Admin;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\AdminAuditLog;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Engagement\Models\Report;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Enums\ListingStatus;
use App\Domain\Listings\Enums\ListingType;
use App\Domain\Listings\Models\Listing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminModerationTest extends TestCase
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
     */
    private function makeListing(User $user, ListingStatus $status = ListingStatus::Pending, array $overrides = []): Listing
    {
        $brand = Brand::query()->whereHas('models')->firstOrFail();
        $model = $brand->models()->where('is_active', true)->firstOrFail();
        $governorate = Governorate::query()->whereHas('areas')->firstOrFail();
        $area = $governorate->areas()->where('is_active', true)->firstOrFail();

        $listing = new Listing([
            'user_id' => $user->id,
            'type' => ListingType::Car,
            'brand_id' => $brand->id,
            'model_id' => $model->id,
            'governorate_id' => $governorate->id,
            'area_id' => $area->id,
            'year' => min((int) now()->year, (int) ($model->year_end ?? now()->year)),
            'price' => 250000,
            'mileage' => 50000,
            'title' => $overrides['title'] ?? 'سيارة للبيع بحالة ممتازة',
            'description' => str_repeat('وصف تفصيلي للسيارة. ', 4),
            'plate_number' => $overrides['plate_number'] ?? 'ABC1234',
            'vin' => $overrides['vin'] ?? 'WVWZZZ1JZXW000001',
        ]);

        $listing->status = $overrides['status'] ?? $status;
        $listing->content_version = $overrides['content_version'] ?? 1;
        $listing->reports_count = $overrides['reports_count'] ?? 0;
        $listing->submitted_at = $overrides['submitted_at'] ?? now();

        if ($listing->status === ListingStatus::Published) {
            $listing->published_at = now();
            $listing->first_published_at = now();
            $listing->expires_at = now()->addDays(30);
        }

        $listing->save();

        return $listing->fresh();
    }

    public function test_pending_queue_lists_only_pending_listings(): void
    {
        $seller = User::factory()->create();
        $pending = $this->makeListing($seller, ListingStatus::Pending, ['title' => 'إعلان بانتظار المراجعة الأول']);
        $published = $this->makeListing($seller, ListingStatus::Published, ['title' => 'إعلان منشور مستبعد من الطابور']);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/listings?status=pending')
            ->assertOk()
            ->assertSee($pending->title)
            ->assertDontSee($published->title);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/listings')
            ->assertOk()
            ->assertSee($pending->title)
            ->assertSee($published->title);
    }

    public function test_listing_detail_masks_sensitive_data_by_default(): void
    {
        $seller = User::factory()->create(['phone' => '+201012345678']);
        $listing = $this->makeListing($seller, ListingStatus::Pending, [
            'plate_number' => 'ABC1234',
            'vin' => 'WVWZZZ1JZXW000001',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/listings/'.$listing->public_id)
            ->assertOk()
            ->assertSee('+2010****78')
            ->assertSee('ABC****34')
            ->assertSee('WVW****01')
            ->assertDontSee('+201012345678')
            ->assertDontSee('ABC1234')
            ->assertDontSee('WVWZZZ1JZXW000001');
    }

    public function test_reveal_sensitive_data_is_super_admin_only_and_audited(): void
    {
        $seller = User::factory()->create(['phone' => '+201012345678']);
        $listing = $this->makeListing($seller);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/reveal')
            ->assertForbidden();

        $this->assertDatabaseMissing('admin_audit_logs', ['action' => 'listing.sensitive_revealed']);

        $this->actingAs($this->superAdmin, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/reveal', ['reason' => 'تحقق من بلاغ'])
            ->assertRedirect()
            ->assertSessionHas('revealed', fn (array $revealed): bool => $revealed['phone'] === '+201012345678'
                && $revealed['plate_number'] === 'ABC1234'
                && $revealed['vin'] === 'WVWZZZ1JZXW000001');

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->superAdmin->id,
            'action' => 'listing.sensitive_revealed',
        ]);
    }

    public function test_approve_publishes_listing_and_records_side_effects(): void
    {
        $seller = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Pending);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/approve', [
                'content_version' => $listing->content_version,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $listing->fresh();

        $this->assertSame(ListingStatus::Published, $fresh->status);
        $this->assertNotNull($fresh->published_at);
        $this->assertNotNull($fresh->expires_at);
        $this->assertSame($this->moderator->id, (int) $fresh->reviewed_by_admin_id);

        $this->assertDatabaseHas('listing_status_history', [
            'listing_id' => $listing->id,
            'from_status' => 'pending',
            'to_status' => 'published',
            'actor_type' => 'admin',
            'actor_id' => $this->moderator->id,
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->moderator->id,
            'action' => 'listing.approved',
            'entity_type' => 'Listing',
            'entity_id' => $listing->public_id,
        ]);
        $this->assertDatabaseHas('analytics_events', [
            'event_name' => 'listing_approved',
            'listing_id' => $listing->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $seller->id,
            'notifiable_type' => User::class,
        ]);
    }

    public function test_approve_rejects_stale_content_version(): void
    {
        $listing = $this->makeListing(User::factory()->create(), ListingStatus::Pending, ['content_version' => 3]);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/approve', [
                'content_version' => 1,
            ])
            ->assertStatus(409);

        $this->assertSame(ListingStatus::Pending, $listing->fresh()->status);
    }

    public function test_reject_requires_valid_reason_and_notifies_with_sms(): void
    {
        $seller = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Pending);

        $this->actingAs($this->moderator, 'admin')
            ->from('/admin/listings/'.$listing->public_id)
            ->post('/admin/listings/'.$listing->public_id.'/reject', [
                'rejection_reason_code' => 'not-a-reason',
            ])
            ->assertSessionHasErrors('rejection_reason_code');

        $this->assertSame(ListingStatus::Pending, $listing->fresh()->status);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/reject', [
                'rejection_reason_code' => 'low_quality_photos',
                'moderation_note' => 'الصور غير واضحة',
                'content_version' => $listing->content_version,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $fresh = $listing->fresh();
        $this->assertSame(ListingStatus::Rejected, $fresh->status);
        $this->assertSame('low_quality_photos', $fresh->rejection_reason_code);
        $this->assertSame('الصور غير واضحة', $fresh->moderation_note);

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->moderator->id,
            'action' => 'listing.rejected',
        ]);
        $this->assertDatabaseHas('analytics_events', ['event_name' => 'listing_rejected']);
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $seller->id,
            'channel' => 'sms',
            'status' => 'sent',
        ]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $seller->id]);
    }

    public function test_suspend_and_restore_transition_and_audit(): void
    {
        $seller = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Published);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/suspend', [
                'moderation_note' => 'مخالفة الشروط',
            ])
            ->assertRedirect();

        $this->assertSame(ListingStatus::Suspended, $listing->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.suspended']);
        $this->assertDatabaseHas('analytics_events', ['event_name' => 'listing_suspended']);

        $this->actingAs($this->superAdmin, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/restore', [
                'moderation_note' => 'تمت المراجعة',
            ])
            ->assertRedirect();

        $this->assertSame(ListingStatus::Published, $listing->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.restored']);
        $this->assertDatabaseHas('analytics_events', ['event_name' => 'listing_restored']);
    }

    public function test_admin_delete_soft_deletes_listing(): void
    {
        $listing = $this->makeListing(User::factory()->create(), ListingStatus::Published);

        $this->actingAs($this->moderator, 'admin')
            ->delete('/admin/listings/'.$listing->public_id)
            ->assertRedirect();

        $this->assertSoftDeleted('listings', ['id' => $listing->id, 'status' => 'deleted']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.deleted']);
        $this->assertDatabaseHas('analytics_events', ['event_name' => 'listing_deleted']);
    }

    public function test_reports_index_and_show_render(): void
    {
        $seller = User::factory()->create();
        $reporter = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Published, ['reports_count' => 1]);

        Report::query()->create([
            'listing_id' => $listing->id,
            'reporter_user_id' => $reporter->id,
            'reason_code' => 'fraud',
            'description' => 'يبدو احتيالاً',
            'status' => 'open',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/reports')
            ->assertOk()
            ->assertSee($listing->title);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/reports/'.$listing->public_id)
            ->assertOk()
            ->assertSee('يبدو احتيالاً');
    }

    public function test_report_action_suspends_listing_and_recounts_open_reports(): void
    {
        $seller = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Published, ['reports_count' => 2]);

        $first = Report::query()->create([
            'listing_id' => $listing->id,
            'reporter_user_id' => User::factory()->create()->id,
            'reason_code' => 'fraud',
            'status' => 'open',
        ]);

        Report::query()->create([
            'listing_id' => $listing->id,
            'reporter_user_id' => User::factory()->create()->id,
            'reason_code' => 'wrong_info',
            'status' => 'open',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/reports/'.$first->id.'/action', ['note' => 'مخالفة مؤكدة'])
            ->assertRedirect();

        $this->assertSame('actioned', $first->fresh()->status);
        $this->assertSame($this->moderator->id, (int) $first->fresh()->reviewed_by_admin_id);
        $this->assertSame(ListingStatus::Suspended, $listing->fresh()->status);
        $this->assertSame(1, (int) $listing->fresh()->reports_count);

        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'report.actioned']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.suspended']);
        $this->assertDatabaseHas('analytics_events', [
            'event_name' => 'listing_suspended',
            'listing_id' => $listing->id,
        ]);
        $this->assertDatabaseHas('listing_status_history', [
            'listing_id' => $listing->id,
            'to_status' => 'suspended',
            'actor_type' => 'admin',
            'reason_code' => 'report_actioned',
        ]);
    }

    public function test_report_dismiss_keeps_listing_published_and_recounts(): void
    {
        $seller = User::factory()->create();
        $listing = $this->makeListing($seller, ListingStatus::Published, ['reports_count' => 1]);

        $report = Report::query()->create([
            'listing_id' => $listing->id,
            'reporter_user_id' => User::factory()->create()->id,
            'reason_code' => 'other',
            'status' => 'open',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/reports/'.$report->id.'/dismiss')
            ->assertRedirect();

        $this->assertSame('dismissed', $report->fresh()->status);
        $this->assertSame(ListingStatus::Published, $listing->fresh()->status);
        $this->assertSame(0, (int) $listing->fresh()->reports_count);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'report.dismissed']);
    }

    public function test_user_phone_visibility_and_suspend_reactivate(): void
    {
        $user = User::factory()->create([
            'phone' => '+201055566677',
            'name' => 'مستخدم للاختبار',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/users/'.$user->id)
            ->assertOk()
            ->assertSee('+2010****77')
            ->assertDontSee('+201055566677');

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/users/'.$user->id)
            ->assertOk()
            ->assertSee('+201055566677');

        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->superAdmin->id,
            'action' => 'user.phone_revealed',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/users/'.$user->id.'/suspend')
            ->assertRedirect();

        $this->assertSame('suspended', $user->fresh()->status->value);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.suspended']);

        $this->actingAs($this->moderator, 'admin')
            ->post('/admin/users/'.$user->id.'/reactivate')
            ->assertRedirect();

        $this->assertSame('active', $user->fresh()->status->value);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.reactivated']);
    }

    public function test_user_search_matches_masked_phone_input(): void
    {
        $user = User::factory()->create([
            'phone' => '+201055566677',
            'name' => 'بحث بالهاتف',
        ]);

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/users?q=01055566677')
            ->assertOk()
            ->assertSee('بحث بالهاتف');

        $this->actingAs($this->moderator, 'admin')
            ->get('/admin/users?q=غير-موجود-نهائياً')
            ->assertOk()
            ->assertDontSee('بحث بالهاتف');
    }

    public function test_super_admin_updates_settings_and_is_audited(): void
    {
        $payload = [
            'images_min' => 4,
            'images_max' => 12,
            'image_max_mb' => 8,
            'listing_ttl_days' => 20,
            'otp_ttl_seconds' => 240,
            'otp_cooldown_seconds' => 45,
            'otp_hourly_limit' => 4,
            'otp_daily_limit' => 8,
            'contact_reveal_daily_limit' => 25,
            'report_daily_limit' => 9,
            'report_auto_hide_threshold' => 2,
            'delete_otp_hourly_limit' => 3,
            'sms_rejection_enabled' => 0,
        ];

        $this->actingAs($this->superAdmin, 'admin')
            ->put('/admin/settings', $payload)
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('settings', ['key' => 'images_min']);
        $this->assertDatabaseHas('admin_audit_logs', [
            'admin_id' => $this->superAdmin->id,
            'action' => 'setting.updated',
        ]);
    }

    public function test_settings_validation_rejects_inconsistent_limits(): void
    {
        $payload = [
            'images_min' => 10,
            'images_max' => 5,
            'image_max_mb' => 8,
            'listing_ttl_days' => 20,
            'otp_ttl_seconds' => 240,
            'otp_cooldown_seconds' => 45,
            'otp_hourly_limit' => 4,
            'otp_daily_limit' => 8,
            'contact_reveal_daily_limit' => 25,
            'report_daily_limit' => 9,
            'report_auto_hide_threshold' => 2,
            'delete_otp_hourly_limit' => 3,
            'sms_rejection_enabled' => 1,
        ];

        $this->actingAs($this->superAdmin, 'admin')
            ->from('/admin/settings')
            ->put('/admin/settings', $payload)
            ->assertSessionHasErrors('images_min');
    }

    public function test_feature_flag_toggle_and_audit(): void
    {
        $this->actingAs($this->superAdmin, 'admin')
            ->put('/admin/feature-flags/push_notifications_enabled', ['is_enabled' => 0])
            ->assertRedirect();

        $this->assertDatabaseHas('feature_flags', ['key' => 'push_notifications_enabled']);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'feature_flag.updated',
            'admin_id' => $this->superAdmin->id,
        ]);
    }

    public function test_audit_log_page_and_csv_export(): void
    {
        AdminAuditLog::query()->create([
            'admin_id' => $this->superAdmin->id,
            'action' => 'listing.approved',
            'entity_type' => 'Listing',
            'entity_id' => 'TESTID',
        ]);

        $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs?action=listing.approved')
            ->assertOk()
            ->assertSee('listing.approved');

        $response = $this->actingAs($this->superAdmin, 'admin')
            ->get('/admin/audit-logs/export?action=listing.approved');

        $response->assertOk();
        $this->assertStringContainsString('listing.approved', $response->streamedContent());
    }

    public function test_admin_management_guards_last_super_admin_and_self(): void
    {
        $this->actingAs($this->superAdmin, 'admin');

        $this->post('/admin/admins/'.$this->superAdmin->id.'/toggle')
            ->assertSessionHasErrors('admin');

        $this->put('/admin/admins/'.$this->superAdmin->id.'/role', ['role' => 'moderator'])
            ->assertSessionHasErrors('role');

        $this->assertTrue($this->superAdmin->fresh()->is_active);
        $this->assertTrue($this->superAdmin->fresh()->isSuperAdmin());

        $this->post('/admin/admins', [
            'name' => 'New Moderator',
            'email' => 'new-mod@example.com',
            'role' => 'moderator',
            'password' => 'password123',
        ])->assertRedirect();

        $new = Admin::query()->where('email', 'new-mod@example.com')->firstOrFail();
        $this->assertSame(AdminRole::Moderator, $new->role);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.created']);

        $this->post('/admin/admins/'.$new->id.'/toggle')->assertRedirect();
        $this->assertFalse($new->fresh()->is_active);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.disabled']);

        $this->put('/admin/admins/'.$new->id.'/role', ['role' => 'super_admin'])->assertRedirect();
        $this->assertSame(AdminRole::SuperAdmin, $new->fresh()->role);
    }
}
