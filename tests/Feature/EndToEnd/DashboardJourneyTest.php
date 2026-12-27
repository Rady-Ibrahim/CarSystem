<?php

namespace Tests\Feature\EndToEnd;

use App\Domain\Admin\Enums\AdminRole;
use App\Domain\Admin\Models\CatalogImport;
use App\Domain\Auth\Models\Admin;
use App\Domain\Auth\Models\User;
use App\Domain\Engagement\Models\Report;
use App\Domain\Geo\Models\Governorate;
use App\Domain\Listings\Enums\ListingStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsListings;
use Tests\TestCase;

class DashboardJourneyTest extends TestCase
{
    use BuildsListings;
    use RefreshDatabase;

    private Admin $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake((string) config('catalog.disk', 'local'));

        $this->superAdmin = Admin::query()->create([
            'name' => 'Super Admin',
            'email' => 'super@example.com',
            'password' => 'password123',
            'role' => AdminRole::SuperAdmin,
            'is_active' => true,
        ]);
    }

    private function loginAsSuperAdmin(): void
    {
        $this->post('/admin/login', [
            'email' => $this->superAdmin->email,
            'password' => 'password123',
        ])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($this->superAdmin, 'admin');
    }

    public function test_moderation_and_report_journey_links_mobile_api_and_dashboard(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');

        $this->loginAsSuperAdmin();

        $this->get('/admin')->assertOk();

        $seller = User::factory()->create([
            'phone' => '+201012345678',
            'name' => 'بائع تجريبي',
        ]);
        $reporter = User::factory()->create(['name' => 'مُبلِّغ']);

        $title = 'تويوتا كورولا للبيع في القاهرة بحالة ممتازة';
        $listing = $this->makeListing($seller, ListingStatus::Pending, ['title' => $title]);
        $this->makeReadyImages($listing, 5);

        $this->get('/admin/listings?status=pending')
            ->assertOk()
            ->assertSee($title);

        $this->get('/admin/listings/'.$listing->public_id)
            ->assertOk()
            ->assertSee('+2010****78')
            ->assertSee('ABC****34')
            ->assertDontSee('+201012345678')
            ->assertDontSee('ABC1234');

        $this->post('/admin/listings/'.$listing->public_id.'/approve', [
            'content_version' => $listing->content_version,
        ])->assertRedirect()->assertSessionHas('status');

        $fresh = $listing->fresh();
        $this->assertSame(ListingStatus::Published, $fresh->status);
        $this->assertNotNull($fresh->published_at);
        $this->assertNotNull($fresh->expires_at);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'listing.approved',
            'entity_id' => $listing->public_id,
        ]);

        $this->getJson('/api/v1/listings/'.$listing->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $listing->public_id)
            ->assertJsonPath('data.seller.display_name', 'بائع تجريبي');

        $reporterHeaders = $this->authHeaders($reporter);
        $this->app['auth']->forgetGuards();

        $this->withHeaders($reporterHeaders)
            ->postJson('/api/v1/listings/'.$listing->public_id.'/reports', [
                'reason_code' => 'fraud',
                'description' => 'يبدو احتيالاً في السعر المعلن',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'open');

        $this->actingAs($this->superAdmin, 'admin');

        $this->get('/admin/reports')
            ->assertOk()
            ->assertSee($title);

        $this->get('/admin/reports/'.$listing->public_id)
            ->assertOk()
            ->assertSee('يبدو احتيالاً في السعر المعلن');

        $report = Report::query()->where('listing_id', $listing->id)->firstOrFail();

        $this->post('/admin/reports/'.$report->id.'/action', ['note' => 'مخالفة مؤكدة'])
            ->assertRedirect();

        $this->assertSame('actioned', $report->fresh()->status);
        $this->assertSame(ListingStatus::Suspended, $listing->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'report.actioned']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.suspended']);

        $ownerHeaders = $this->authHeaders($seller);
        $this->app['auth']->forgetGuards();

        $notifications = $this->withHeaders($ownerHeaders)
            ->getJson('/api/v1/notifications')
            ->assertOk();

        $statuses = collect($notifications->json('data'))->pluck('status')->all();
        $this->assertContains('published', $statuses);
        $this->assertContains('suspended', $statuses);

        $this->withHeaders($ownerHeaders)
            ->getJson('/api/v1/my/listings/'.$listing->public_id)
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->actingAs($this->superAdmin, 'admin')
            ->post('/admin/listings/'.$listing->public_id.'/restore', [
                'moderation_note' => 'تمت المراجعة وإعادة النشر',
            ])
            ->assertRedirect();

        $this->assertSame(ListingStatus::Published, $listing->fresh()->status);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'listing.restored']);

        $this->getJson('/api/v1/listings/'.$listing->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $listing->public_id);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    public function test_catalog_import_and_super_admin_settings_reflect_in_public_api(): void
    {
        $this->loginAsSuperAdmin();

        $this->post('/admin/catalog/governorates', [
            'name_ar' => 'محافظة اختبار',
            'name_en' => 'Test Governorate',
            'is_active' => true,
            'sort_order' => 50,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $governorate = Governorate::query()->where('name_ar', 'محافظة اختبار')->firstOrFail();

        $this->getJson('/api/v1/lookups/governorates')
            ->assertOk()
            ->assertJsonFragment(['id' => $governorate->id, 'name_ar' => 'محافظة اختبار']);

        $this->post('/admin/catalog/areas', [
            'governorate_id' => $governorate->id,
            'name_ar' => 'منطقة اختبار',
            'name_en' => 'Test Area',
            'sort_order' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->getJson('/api/v1/lookups/governorates/'.$governorate->id.'/areas')
            ->assertOk()
            ->assertJsonFragment(['name_ar' => 'منطقة اختبار']);

        $cairo = Governorate::query()->where('slug', 'cairo')->firstOrFail();
        $csv = $this->csv(
            ['governorate_slug', 'name_ar', 'name_en', 'is_active', 'sort_order'],
            [
                ['cairo', 'منطقة مستوردة للاختبار', 'Imported E2E Area', '1', '30'],
                ['giza', 'منطقة مستوردة ثانية', 'Imported E2E Area Two', '1', '31'],
            ],
        );

        $this->post('/admin/imports', [
            'type' => 'areas',
            'file' => UploadedFile::fake()->createWithContent('areas.csv', $csv),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $import = CatalogImport::query()->latest('id')->firstOrFail();
        $this->assertSame('completed', $import->status);
        $this->assertSame(2, $import->created_rows);
        $this->assertDatabaseHas('areas', ['name_ar' => 'منطقة مستوردة للاختبار']);

        $this->get('/admin/imports')
            ->assertOk()
            ->assertSee('رفع ملف CSV');

        $this->get('/admin/imports/'.$import->id)->assertOk();

        $this->getJson('/api/v1/lookups/governorates/'.$cairo->id.'/areas')
            ->assertOk()
            ->assertJsonFragment(['name_ar' => 'منطقة مستوردة للاختبار']);

        $export = $this->get('/admin/imports/export/governorates');
        $export->assertOk();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $export->streamedContent());

        $this->put('/admin/settings', [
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
        ])->assertRedirect()->assertSessionHas('status');

        $this->assertDatabaseHas('settings', ['key' => 'images_min']);

        $this->getJson('/api/v1/app/config')
            ->assertOk()
            ->assertJsonPath('data.limits.images_min', 4)
            ->assertJsonPath('data.limits.images_max', 12);

        $this->get('/admin/feature-flags')->assertOk();

        $this->put('/admin/feature-flags/push_notifications_enabled', ['is_enabled' => 0])
            ->assertRedirect();

        $this->getJson('/api/v1/app/config')
            ->assertOk()
            ->assertJsonPath('data.feature_flags.push_notifications_enabled', false)
            ->assertJsonPath('data.feature_flags.spare_parts_enabled', false);
    }

    public function test_super_admin_manages_admins_and_audit_logs_with_csv_export(): void
    {
        $this->loginAsSuperAdmin();

        $this->post('/admin/admins', [
            'name' => 'New Moderator',
            'email' => 'new-mod@example.com',
            'role' => 'moderator',
            'password' => 'password123',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $newAdmin = Admin::query()->where('email', 'new-mod@example.com')->firstOrFail();
        $this->assertSame(AdminRole::Moderator, $newAdmin->role);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.created']);

        $this->get('/admin/admins')
            ->assertOk()
            ->assertSee('new-mod@example.com');

        $this->post('/admin/admins/'.$newAdmin->id.'/toggle')->assertRedirect();
        $this->assertFalse($newAdmin->fresh()->is_active);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'admin.disabled']);

        $this->put('/admin/admins/'.$newAdmin->id.'/role', ['role' => 'super_admin'])->assertRedirect();
        $this->assertSame(AdminRole::SuperAdmin, $newAdmin->fresh()->role);

        $this->get('/admin/audit-logs?action=admin.created')
            ->assertOk()
            ->assertSee('admin.created');

        $export = $this->get('/admin/audit-logs/export?action=admin.created');
        $export->assertOk();
        $this->assertStringContainsString('admin.created', $export->streamedContent());

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest('admin');
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function csv(array $header, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $header, ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($out, $row, ',', '"', '');
        }

        rewind($out);
        $content = (string) stream_get_contents($out);
        fclose($out);

        return $content;
    }
}
